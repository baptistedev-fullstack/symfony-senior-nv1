#!/usr/bin/env bash
# Usage : bash tests/verifier-course.sh <image>
# Cinq fois, 50 personnes demandent la dernière chambre en même temps : une seule l'obtient, les autres ont un refus clair.
cd "$(dirname "$0")/.."
source tests/commun.sh
preparer senior-nv1-course "${1:-}"
# k6 joint le site par le nom de son service, dans le réseau de Compose : c'est alors l'hôte du site.
export SITE_URL=http://app:8080
# Toutes les demandes viennent de la même adresse.
export BOOKING_LIMIT=100000

# grafana/k6:2.4.0
k6='grafana/k6@sha256:d41bb79cd8de5a7ad619b53570e3712633e8bff0937010a5c6c57a4747e7a276'
courses=5

journal_contient() { # texte : nombre de lignes du journal de PostgreSQL
    dc logs --no-color database | grep -cF -- "$1" || true
}

# Sans aide, les premières demandes finissent en quelques millisecondes et les suivantes voient déjà la suite prise.
# SHARE laisse lire la table mais retient les écritures : les demandes trouvent la suite libre, s'accumulent, puis partent
# ensemble. FrankenPHP lance deux workers par processeur, quatre au moins : une demande attend alors « booking », une autre
# la fin de sa transaction, et deux la chambre. Seules les tables en jeu comptent, pas les compteurs de « cache_items ».
# Pendant l'attente, une seule doit être sur le point d'écrire : les autres attendent le verrou de la chambre (FOR UPDATE).
# Sans lui, l'interblocage ne survient qu'à certaines courses ; ce compte, lui, le voit à chaque fois.
retenir_les_ecritures() {
    sql "SET statement_timeout = '30s';
        DO \$\$ DECLARE ecrivent int; BEGIN
            LOCK TABLE booking IN SHARE MODE;
            WHILE (SELECT count(*) < 3 OR count(*) FILTER (WHERE relation = 'booking'::regclass) = 0 FROM pg_locks
                WHERE NOT granted AND relation IN ('booking'::regclass, 'room'::regclass)) LOOP PERFORM pg_sleep(0.02); END LOOP;
            PERFORM pg_sleep(0.2);
            SELECT count(*) INTO ecrivent FROM pg_locks WHERE NOT granted AND relation = 'booking'::regclass;
            IF ecrivent <> 1 THEN RAISE EXCEPTION '% demandes écrivent en même temps, 1 attendue', ecrivent; END IF;
        END \$\$"
}

# Avant la retenue, qui ne dure que 30 s : une machine neuve n'a pas encore l'image.
docker image inspect "$k6" > /dev/null 2>&1 || docker pull --quiet "$k6" || echec 'l’image de k6 n’a pas pu être téléchargée'

demarrer
echo "Site prêt en $SECONDS s."

for course in $(seq "$courses"); do
    # Des dates différentes : chaque course part d'une suite libre.
    arrivee="$(sql "SELECT current_date + $((course * 30))")"
    depart="$(sql "SELECT current_date + $((course * 30 + 2))")"
    retenir_les_ecritures > "$dossier/retenue" 2>&1 &
    retenue=$!
    lancer -i --network "${projet}_default" -e "SITE=$SITE_URL" -e "ARRIVEE=$arrivee" -e "DEPART=$depart" "$k6" run --quiet - \
        < tests/charge/derniere-chambre.js > "$dossier/k6" 2>&1 \
        || echec "course $course, arrivée le $arrivee" "$(tail -n 5 "$dossier/k6")" "interblocages : $(journal_contient 'deadlock detected')"
    wait "$retenue" || echec "course $course : les demandes n’ont pas attendu leur tour" "$(cat "$dossier/retenue")"
    echo "OK : course $course : $(tail -n 1 "$dossier/k6")"
done

verifier 'une seule réservation par date' "$courses dates, $courses réservations" \
    "$(sql "SELECT count(DISTINCT arrival) || ' dates, ' || count(*) || ' réservations' FROM booking")"
verifier 'interblocages dans le journal de PostgreSQL' 0 "$(journal_contient 'deadlock detected')"
# Sans un seul refus de la contrainte, les demandes seraient passées l'une après l'autre : rien ne serait prouvé.
refus="$(journal_contient 'violates exclusion constraint "booking_no_overlap"')"
[ "$refus" -ge 1 ] || echec 'aucune demande n’a vraiment concouru'
echo "OK : $refus demandes refusées par la contrainte, la course a eu lieu"

echo "Course vérifiée en $SECONDS s."
