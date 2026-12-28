#!/usr/bin/env bash
# Usage : bash tests/verifier-image.sh <image>
# Essaie la vraie image, lancée par compose.prod.yaml. Le premier écart arrête le script ; il supprime ce qu'il a créé.
cd "$(dirname "$0")/.."
source tests/commun.sh
preparer senior-nv1-image "${1:-}"
# Assez bas pour être atteint ici, et différent de la valeur de l'image.
export BOOKING_LIMIT=3

demander() { # chemin, options de curl. Pose $statut ; la réponse est dans les fichiers « corps » et « entetes ».
    local chemin="$1"
    shift
    # 40 s : base arrêtée, la recherche de son nom peut à elle seule en prendre une dizaine.
    statut="$(curl --silent --show-error --max-time 40 --dump-header "$dossier/entetes" --output "$dossier/corps" \
        --write-out '%{http_code} %{time_total}' "$@" "$site$chemin")" \
        || echec "curl ne joint pas $chemin" "code de sortie de curl : $?" "durée : ${statut#* } s"
    statut="${statut% *}"
}

entete() { # nom
    tr -d '\r' < "$dossier/entetes" | sed -n "s/^$1: //p"
}

reserver() { # nom de la personne, origine, adresse IP annoncée : par le formulaire, comme un navigateur
    demander "$sejour"
    [ "$statut" = 200 ] || echec 'la page de réservation' "statut : $statut"
    local jeton
    jeton="$(sed -n 's/.*name="reservation\[_token\]"[^>]*value="\([^"]*\)".*/\1/p' "$dossier/corps")"
    demander "$sejour" --header "Origin: ${2:-$site}" --header "X-Forwarded-For:${3:-}" \
        --data-urlencode "reservation[nom]=$1" --data-urlencode "reservation[_token]=$jeton"
}

annuler() { # une page annulée n'a plus de formulaire : la seconde fois, le jeton est celui d'une page restée ouverte
    demander "$adresse" --header "Referer: $site$adresse"
    local jeton
    jeton="$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' "$dossier/corps")"
    demander "$adresse/annuler" --header "Origin: $site" --header "Referer: $site$adresse" --data-urlencode "_token=${jeton:-csrf-token}"
}

refuser() { # description, message attendu, variables d'environnement
    local description="$1" message="$2" sortie
    shift 2
    if sortie="$(lancer "$@" "$IMAGE" php -r 'echo "démarré";' 2>&1)"; then
        echec "$description : le conteneur a démarré"
    fi
    contient "$description" "$message" "$sortie"
}

echo '== Contenu de l’image'
verifier 'utilisateur' 10001 "$(lancer --entrypoint id "$IMAGE" -u)"
verifier 'rien de superflu, de modifiable ni de factice' 'image examinée' "$(lancer --entrypoint sh "$IMAGE" -c '
    cd /app
    for chemin in tests docs .git .env.dev .env.test .env.local Dockerfile vendor/phpunit vendor/bin/deptrac; do
        [ ! -e "$chemin" ] || echo "présent : $chemin"
    done
    ! command -v composer || echo "présent : composer"
    [ ! -s .env ] || echo "le fichier .env n’est pas vide"
    find . ! -type l -perm /022 | sed "s/^/modifiable : /"
    for chemin in src var/cache/prod vendor; do
        ! touch "$chemin/essai" 2> /dev/null || echo "écriture possible : $chemin"
    done
    grep -rl construction-nv1 . | sed "s/^/valeur de construction : /"
    # Les mêmes commandes, là où elles doivent trouver et écrire : sans elles, ce silence ne prouverait rien.
    [ -n "$(grep -rl HealthController var/cache/prod)" ] && [ -n "$(find config -type f -perm /400)" ] \
        && touch /tmp/essai && echo "image examinée"
')"

echo '== Refus de démarrer'
base=(-e DATABASE_URL=postgresql://app:x@database:5432/app)
refuser 'sans secret' 'APP_SECRET : est absente' "${base[@]}" -e DEFAULT_URI=http://hotel.example
refuser 'secret du dépôt' 'écrite dans le dépôt' "${base[@]}" -e DEFAULT_URI=http://hotel.example \
    -e "$(grep '^APP_SECRET=' .env.dev)"
refuser 'https sans proxy déclaré' 'SYMFONY_TRUSTED_PROXIES : est vide' "${base[@]}" -e DEFAULT_URI=https://hotel.example -e APP_SECRET
verifier 'https avec un proxy' 'démarré' "$(lancer "${base[@]}" -e DEFAULT_URI=https://hotel.example -e APP_SECRET \
    -e SYMFONY_TRUSTED_PROXIES=10.0.0.5 "$IMAGE" php -r 'echo "démarré";')"

echo '== Démarrage'
debut=$SECONDS
demarrer
echo "OK : base, migration, installation et site prêts en $((SECONDS - debut)) s"
# En mode classique, la même ligne annonce « "worker_threads":0 ».
workers="$(dc logs app | sed -n 's/.*"worker_threads":\([0-9]*\).*/\1/p')"
[ "${workers:-0}" -ge 1 ] || echec 'mode worker' "workers : ${workers:-aucune ligne au journal}"
echo "OK : mode worker : $workers workers"
contenu="SELECT (SELECT count(*) FROM doctrine_migration_versions), (SELECT count(*) FROM room_category), (SELECT count(*) FROM room)"
attendu="$(find src/Migrations -name 'Version??????????????.php' | wc -l | tr -d ' ')|4|14"
verifier 'migrations, catégories, chambres' "$attendu" "$(sql "$contenu")"
contient 'migration relancée' 'Already at the latest version' "$(dc run --rm --no-deps migrate 2>&1)"
contient 'installation relancée' 'rien n’a changé' "$(dc run --rm --no-deps install 2>&1)"
verifier 'migrations, catégories, chambres après la relance' "$attendu" "$(sql "$contenu")"
csp="default-src 'none'; style-src 'self'; img-src data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'"
for chemin in /sante/pret /style.css /inconnue; do
    demander "$chemin"
    verifier "$chemin : statut et Referrer-Policy" "$([ "$chemin" = /inconnue ] && echo 404 || echo 200) same-origin" "$statut $(entete Referrer-Policy)"
    verifier "$chemin : Content-Security-Policy" "$csp" "$(entete Content-Security-Policy)"
done

echo '== Durcissement du conteneur'
# Le premier essai prouve que « touch » marche là où il doit marcher.
verifier 'écriture : seulement en mémoire' '/tmp /app/var/cache/prod/pools' "$(dc exec -T app sh -c '
    for d in /tmp /app /app/public /app/var /app/var/cache/prod /app/var/cache/prod/pools; do touch "$d/essai" 2> /dev/null && echo "$d"; done' \
    | paste -s -d ' ' -)"
verifier 'capacités et nouveaux privilèges' 'CapPrm:0000000000000000 CapEff:0000000000000000 CapBnd:0000000000000000 NoNewPrivs:1' \
    "$(dc exec -T app grep -E '^(CapPrm|CapEff|CapBnd|NoNewPrivs):' /proc/1/status | tr -d '\t' | paste -s -d ' ' -)"

echo '== Réservation et annulation'
nom='Zéphyrine Témoin'
sejour="/reserver/double?$(sql "SELECT 'arrivee=' || current_date + 30 || '&depart=' || current_date + 33")&personnes=2"
reserver "$nom" https://autre.example
verifier 'formulaire envoyé par un autre site' '422, 0 réservation' "$statut, $(sql 'SELECT count(*) FROM booking') réservation"
# Sans proxy de confiance, l'adresse annoncée est ignorée : cet envoi compte avec les autres.
reserver "$nom" "$site" 203.0.113.9
verifier 'réservation' 303 "$statut"
adresse="$(entete Location)"
reference="${adresse#/reservations/}"
verifier 'référence en base' "$(printf '%s' "$reference" | tr -d -)" "$(sql 'SELECT reference FROM booking')"

echo '== Hôte étranger'
# Un site malveillant fait pointer son nom vers 127.0.0.1 : son Origin est alors identique à l'hôte.
pirate=(--header 'Host: pirate.example:8080')
demander "$adresse" "${pirate[@]}"
verifier 'lecture par un hôte étranger' 400 "$statut"
! grep -q "$nom" "$dossier/corps" || echec 'un hôte étranger lit la réservation'
# Assez de demandes pour passer par tous les processus : chacun garde l'application en mémoire.
verifier 'chaque processus refuse' '100 400' "$(curl --silent --parallel --output /dev/null --write-out '%{http_code}\n' \
    "${pirate[@]}" "$site/sante/vivant?[1-100]" | sort | uniq -c | xargs)"
demander "$adresse" --header "Host: localhost:${site##*:}"
verifier 'localhost est accepté' 200 "$statut"

echo '== Conteneur recréé'
dc logs --no-color > "$dossier/journaux"
avant="$(dc ps -q app)"
# Lue au démarrage : une valeur figée à la construction ferait partager une seule limite à tous les visiteurs.
export SYMFONY_TRUSTED_PROXIES=private_ranges
demarrer --force-recreate
[ "$avant" != "$(dc ps -q app)" ] || echec 'le conteneur n’a pas été recréé'
demander "$adresse"
verifier 'la réservation est toujours là' 200 "$statut"
contient 'la réservation est au même nom' "$nom" "$(cat "$dossier/corps")"
demander "$adresse" "${pirate[@]}" --header 'X-Forwarded-Host: 127.0.0.1'
verifier 'hôte étranger, bon nom annoncé par le proxy' 400 "$statut"
reserver 'Autre Personne'
verifier 'troisième envoi, encore permis' 303 "$statut"
reserver 'Autre Personne'
verifier 'quatrième envoi : le compteur a survécu' 429 "$statut"
reserver 'Autre Personne' "$site" 203.0.113.9
verifier 'un autre visiteur du proxy a sa propre limite' 303 "$statut"
annuler
verifier 'annulation' "303 $adresse" "$statut $(entete Location)"
verifier 'annulée en base' t "$(sql "SELECT cancelled_at IS NOT NULL FROM booking WHERE reference = '$(printf '%s' "$reference" | tr -d -)'")"
annuler
verifier 'seconde annulation' 422 "$statut"
contient 'seconde annulation' 'déjà annulée' "$(cat "$dossier/corps")"

echo '== Journaux'
# Les cas où l'adresse fuirait : Referer, paramètres, référence mal placée, puis une vraie erreur de Symfony.
demander "/inconnue?nom=$reference" --header "Referer: $site$adresse"
demander "/$reference"
encodee="$(printf '%s' "$reference" | od -An -v -tx1 | tr -d ' \n' | sed 's/../%&/g')"
demander "/$encodee"
verifier 'référence encodée hors de sa page' 404 "$statut"
demander "/r/$(printf '%s' "$reference" | sed 's/-/%2D/g')"
dc stop database > /dev/null 2>&1
demander "$adresse" --header "Referer: $site$adresse"
verifier 'base arrêtée' 500 "$statut"
demander "/reservations%2F$reference"
verifier 'barre encodée : la page de réservation est bien demandée' 500 "$statut"
dc logs --no-color >> "$dossier/journaux"
# D'abord la preuve que ces requêtes sont au journal, sous leur forme masquée.
acces() { # méthode, adresse masquée, statut
    contient "journal de Caddy : $1 $3" "\"uri\":\"$2\"" \
        "$(grep '"logger":"http.log.access"' "$dossier/journaux" | grep "\"method\":\"$1\"" | grep "\"status\":$3" || true)"
}
acces GET '/reservations/…' 200
acces POST '/reservations/…/annuler' 303
acces POST '/reserver/double' 303
acces GET '/inconnue' 404
verifier 'journal de Caddy : adresses inconnues qui portent la référence, masquées en entier' 3 \
    "$(grep '"uri":"/…"' "$dossier/journaux" | grep -c '"status":404')"
acces GET '/reservations/…' 500
acces GET '/…' 500
symfony="$(grep 'Matched route' "$dossier/journaux" || true)"
contient 'journal de Symfony, écrit à cause de l’erreur' "$site/reservations/…\",\"method\":\"GET\"" "$symfony"
contient 'journal de Symfony, barre encodée' "$site/…\",\"method\":\"GET\"" "$symfony"
for secret in "$reference" "$encodee" "$(printf '%s' "$reference" | tr -d -)" "$nom" Zéphyrine 'Z\u00e9phyrine' Referer '"Location"' personnes=; do
    ! grep -qiF -- "$secret" "$dossier/journaux" || echec "« $secret » est dans les journaux" "$(grep -iF -m 1 -- "$secret" "$dossier/journaux")"
done
echo "OK : ni référence, ni nom, ni Referer, ni Location, ni paramètres dans $(wc -l < "$dossier/journaux" | tr -d ' ') lignes"

echo "Image vérifiée en $SECONDS s."
