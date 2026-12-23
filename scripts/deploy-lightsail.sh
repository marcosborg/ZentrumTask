#!/usr/bin/env bash
set -Eeuo pipefail

IMAGE_URI="${1:?Image URI is required}"
WEB_CONTAINER="zentrum-tvde-web"
WORKER_CONTAINER="zentrum-tvde-worker"
SCHEDULER_CONTAINER="zentrum-tvde-scheduler"
CONTAINERS=("$WEB_CONTAINER" "$WORKER_CONTAINER" "$SCHEDULER_CONTAINER")
DOCKER_NETWORK="zentrum-tvde-net"
DOCKER_HOST_GATEWAY="172.30.50.1"
DATABASE_MANAGEMENT_DIRECTORY="/var/lib/zentrum/database-management"
FIREBASE_DIRECTORY="/var/lib/zentrum/firebase"

declare -A previous_images
temporary_directory="$(mktemp -d)"
deployment_started=false

cleanup() {
    sudo rm -rf "$temporary_directory"
}

verify_candidate_seo() {
    python3 - <<'PY'
from html.parser import HTMLParser
from http.client import HTTPConnection
import json
import xml.etree.ElementTree as ET

host = "zentrum-tvde.com"
paths = ["/", "/frota", "/slot", "/publicidade", "/aluguer-carrinhas"]


def fetch(path):
    connection = HTTPConnection("127.0.0.1", 8081, timeout=15)
    try:
        connection.request("GET", path, headers={"Host": host, "X-Forwarded-Proto": "https"})
        response = connection.getresponse()
        if response.status != 200:
            raise SystemExit(f"SEO check failed: {path} returned HTTP {response.status}")
        return response.read()
    finally:
        connection.close()


def has_product(value):
    if isinstance(value, list):
        return any(has_product(child) for child in value)
    if not isinstance(value, dict):
        return False
    types = value.get("@type", [])
    if isinstance(types, str):
        types = [types]
    return any(t.rsplit("/", 1)[-1] == "Product" for t in types) or any(
        has_product(child) for child in value.values()
    )


class Page(HTMLParser):
    def __init__(self):
        super().__init__()
        self.canonicals = []
        self.headings = 0
        self.product = False
        self.json_ld = False

    def handle_starttag(self, tag, attrs):
        attributes = dict(attrs)
        if tag == "link" and "canonical" in attributes.get("rel", "").lower().split():
            self.canonicals.append(attributes.get("href"))
        if tag == "h1":
            self.headings += 1
        if any(t.endswith("/Product") for t in attributes.get("itemtype", "").split()):
            self.product = True
        if tag == "script":
            self.json_ld = attributes.get("type") == "application/ld+json"

    def handle_endtag(self, tag):
        if tag == "script":
            self.json_ld = False

    def handle_data(self, data):
        if self.json_ld and has_product(json.loads(data)):
            self.product = True


ns = "{http://www.sitemaps.org/schemas/sitemap/0.9}"
root = ET.fromstring(fetch("/sitemap.xml"))
if root.tag != ns + "urlset":
    raise SystemExit("SEO check failed: expected a sitemap URL set")
locations = [node.text for node in root.findall(f"{ns}url/{ns}loc")]

for path in paths:
    expected = f"https://{host}{path}"
    if locations.count(expected) != 1:
        raise SystemExit(f"SEO check failed: missing or duplicate sitemap entry for {path}")
    page = Page()
    page.feed(fetch(path).decode("utf-8"))
    page.close()
    if page.canonicals != [expected] or page.headings != 1:
        raise SystemExit(f"SEO check failed: {path} must have one self-canonical URL and one H1")
    if path in ("/", "/frota") and page.product:
        raise SystemExit(f"SEO check failed: keep Product markup on vehicle detail pages, not {path}")
print("Candidate sitemap and five main pages passed SEO checks.")
PY
}

start_container() {
    local name="$1"
    local image="$2"
    local command="$3"
    local environment_file="$temporary_directory/${name}.env"
    local arguments=(--detach --name "$name" --restart always --network "$DOCKER_NETWORK" --add-host "host.docker.internal:${DOCKER_HOST_GATEWAY}" --env-file "$environment_file")
    arguments+=(--mount "type=bind,source=${DATABASE_MANAGEMENT_DIRECTORY},target=/var/www/html/storage/app/private/database-management")
    arguments+=(--mount "type=bind,source=${FIREBASE_DIRECTORY},target=/var/www/html/storage/app/private/firebase,readonly")

    if [[ "$name" == "$WEB_CONTAINER" ]]; then
        arguments+=(--publish 127.0.0.1:8080:80)
    fi

    sudo docker run "${arguments[@]}" "$image" "$command" >/dev/null
}

rollback() {
    trap - ERR
    set +e

    if [[ "$deployment_started" != true ]]; then
        return
    fi

    echo "Deployment failed; restoring previous Lightsail containers." >&2

    for name in "${CONTAINERS[@]}"; do
        sudo docker rm --force "$name" >/dev/null 2>&1 || true
    done

    start_container "$WEB_CONTAINER" "${previous_images[$WEB_CONTAINER]}" web
    start_container "$WORKER_CONTAINER" "${previous_images[$WORKER_CONTAINER]}" worker
    start_container "$SCHEDULER_CONTAINER" "${previous_images[$SCHEDULER_CONTAINER]}" scheduler
}

trap rollback ERR
trap cleanup EXIT

sudo mkdir -p "$DATABASE_MANAGEMENT_DIRECTORY"
sudo chown 33:33 "$DATABASE_MANAGEMENT_DIRECTORY"
sudo chmod 700 "$DATABASE_MANAGEMENT_DIRECTORY"
sudo mkdir -p "$FIREBASE_DIRECTORY"
sudo chown 33:33 "$FIREBASE_DIRECTORY"
sudo chmod 700 "$FIREBASE_DIRECTORY"

for name in "${CONTAINERS[@]}"; do
    previous_images["$name"]="$(sudo docker inspect "$name" --format '{{.Config.Image}}')"
    sudo docker inspect "$name" --format '{{range .Config.Env}}{{println .}}{{end}}' > "$temporary_directory/${name}.env"
    chmod 600 "$temporary_directory/${name}.env"
    sed -i '/^DB_MODE=/d; /^DB_BACKUP_DISK=/d; /^FCM_SERVICE_ACCOUNT=/d' "$temporary_directory/${name}.env"
    printf 'DB_MODE=production\nDB_BACKUP_DISK=s3\nFCM_SERVICE_ACCOUNT=firebase/firebase-service-account.json\n' >> "$temporary_directory/${name}.env"
done

for legacy_name in zentrum-web zentrum-worker zentrum-scheduler; do
    sudo docker rm --force "$legacy_name" >/dev/null 2>&1 || true
done

sudo docker pull "$IMAGE_URI"

echo "Running database migrations."
sudo docker run --rm \
    --network "$DOCKER_NETWORK" \
    --add-host "host.docker.internal:${DOCKER_HOST_GATEWAY}" \
    --env-file "$temporary_directory/${WEB_CONTAINER}.env" \
    --mount "type=bind,source=${DATABASE_MANAGEMENT_DIRECTORY},target=/var/www/html/storage/app/private/database-management" \
    --mount "type=bind,source=${FIREBASE_DIRECTORY},target=/var/www/html/storage/app/private/firebase,readonly" \
    "$IMAGE_URI" php artisan migrate --force

echo "Checking the new image before switching production traffic."
sudo docker rm --force "${WEB_CONTAINER}-candidate" >/dev/null 2>&1 || true
sudo docker run --detach \
    --name "${WEB_CONTAINER}-candidate" \
    --network "$DOCKER_NETWORK" \
    --add-host "host.docker.internal:${DOCKER_HOST_GATEWAY}" \
    --env-file "$temporary_directory/${WEB_CONTAINER}.env" \
    --publish 127.0.0.1:8081:80 \
    --mount "type=bind,source=${FIREBASE_DIRECTORY},target=/var/www/html/storage/app/private/firebase,readonly" \
    "$IMAGE_URI" web >/dev/null

for _ in {1..30}; do
    if curl --fail --silent --show-error http://127.0.0.1:8081/up >/dev/null; then
        break
    fi

    sleep 2
done

curl --fail --silent --show-error http://127.0.0.1:8081/up >/dev/null
if ! verify_candidate_seo; then
    sudo docker rm --force "${WEB_CONTAINER}-candidate" >/dev/null
    echo "SEO checks failed. Production traffic was not switched." >&2
    exit 1
fi
sudo docker rm --force "${WEB_CONTAINER}-candidate" >/dev/null

deployment_started=true
for name in "${CONTAINERS[@]}"; do
    sudo docker rm --force "$name" >/dev/null
done

start_container "$WEB_CONTAINER" "$IMAGE_URI" web
start_container "$WORKER_CONTAINER" "$IMAGE_URI" worker
start_container "$SCHEDULER_CONTAINER" "$IMAGE_URI" scheduler

for _ in {1..30}; do
    if [[ "$(sudo docker inspect "$WEB_CONTAINER" --format '{{.State.Running}}')" == "true" ]] \
        && curl --fail --silent --show-error http://127.0.0.1:8080/up >/dev/null; then
        deployment_started=false
        echo "Lightsail production deployment completed: $IMAGE_URI"
        exit 0
    fi

    sleep 2
done

curl --fail --silent --show-error http://127.0.0.1:8080/up >/dev/null
