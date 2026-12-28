# Lu avec « source » par verifier-image.sh, verifier-course.sh, scanner-image.sh et verifier-envoi.sh. Compatible bash 3.2 (macOS) et bash 5.
set -euo pipefail
export LC_ALL=C

echec() { # message, détails
    echo "ÉCHEC : $1" >&2
    shift
    [ $# -eq 0 ] || printf '  %s\n' "$@" >&2
    exit 1
}

verifier() { # description, attendu, reçu
    [ "$2" = "$3" ] || echec "$1" "attendu : $2" "reçu    : $3"
    echo "OK : $1 : $2"
}

contient() { # description, texte cherché, où
    case "$3" in
        *"$2"*) echo "OK : $1 : « $2 »" ;;
        *) echec "$1" "attendu : $2" "reçu    : $3" ;;
    esac
}

# Un projet Compose au nom unique : deux lancements ne se gênent pas, et rien d'autre n'est touché.
preparer() { # nom du projet, image
    [ -n "$2" ] || { echo "Usage : bash $0 <image>" >&2; exit 2; }
    docker image inspect "$2" > /dev/null 2>&1 || echec "l'image « $2 » n'existe pas : docker build -t $2 ."
    projet="$1-$$-$RANDOM"
    dossier="$(mktemp -d)"

    APP_SECRET="$(openssl rand -hex 32)"
    POSTGRES_PASSWORD="$(openssl rand -hex 16)"
    # Port 0 : Docker en choisit un libre.
    export IMAGE="$2" APP_SECRET POSTGRES_PASSWORD APP_PORT=0 SITE_URL=http://127.0.0.1
    unset PROD_DATABASE_URL SYMFONY_TRUSTED_PROXIES FRANKENPHP_CONFIG

    trap nettoyer EXIT
    trap 'exit 130' INT TERM HUP
}

nettoyer() {
    local code=$? filtre="label=com.docker.compose.project=$projet"
    trap - EXIT
    trap '' INT TERM HUP
    set +e
    if [ "$code" -ne 0 ]; then
        echo '--- dernières lignes des journaux' >&2
        dc logs --no-color --tail 15 >&2
    fi
    docker rm -f "$projet-essai" > /dev/null 2>&1
    dc down -v --remove-orphans > "$dossier/arret" 2>&1
    if [ -n "$(docker ps -aq --filter "$filtre")$(docker volume ls -q --filter "$filtre")$(docker network ls -q --filter "$filtre")" ]; then
        echo "ÉCHEC : il reste des éléments du projet $projet." >&2
        cat "$dossier/arret" >&2
        [ "$code" -ne 0 ] || code=1
    fi
    rm -rf "$dossier"
    exit "$code"
}

dc() {
    docker compose -p "$projet" -f compose.prod.yaml "$@" < /dev/null
}

lancer() { # arguments de docker run : un conteneur seul, sans Compose
    docker run --rm --name "$projet-essai" "$@"
}

demarrer() { # options de docker compose up
    dc up -d --wait "$@" app > "$dossier/demarrage" 2>&1 || echec 'le site ne démarre pas' "$(tail -n 15 "$dossier/demarrage")"
    site="http://$(dc port app 8080)"
}

sql() {
    dc exec -T database psql -U app -d app -v ON_ERROR_STOP=1 -qtA -c "$1"
}
