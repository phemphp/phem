#!/bin/sh
# Creates an app from starter/ as `composer create-project phem/starter` does, with the phem/phem
# of this checkout and the phemc of the PATH (or $PHEMC_BIN). Then it runs the tests of the app,
# starts its server (bin/dev), and loads the page and its files.
set -eu

root=$(cd "$(dirname "$0")/.." && pwd)
work=$(mktemp -d)
server=
trap '[ -z "$server" ] || kill -- "-$server" 2>/dev/null || true; rm -rf "$work"' EXIT

# The app requires the last release: this checkout takes its place. A checkout has no release to
# download phemc from, so the package gets the binary under the name that bin/phemc looks for.
version=$(sed -n 's/.*"phem\/phem": "^\([0-9.]*\)".*/\1.999/p' "$root/starter/composer.json")
mkdir "$work/phem"
for path in bin/phemc src config templates assets/dist assets/ui assets/package.json examples/ui docs/ui.md composer.json; do
    mkdir -p "$work/phem/$(dirname "$path")"
    cp -R "$root/$path" "$work/phem/$path"
done
case "$(uname -s)" in
    Darwin) system=mac ;;
    *) system=linux ;;
esac
cp "${PHEMC_BIN:-$(command -v phemc)}" "$work/phem/bin/phemc-$system-$(uname -m)"

cp -R "$root/starter" "$work/starter"
rm -rf "$work/starter/vendor" "$work/starter/var"
composer config --working-dir="$work/starter" repositories.phem "{\"type\": \"path\", \"url\": \"$work/phem\", \"options\": {\"symlink\": false, \"versions\": {\"phem/phem\": \"$version\"}}}"

cd "$work"
composer create-project phem/starter app --no-interaction --stability=dev \
    --repository="{\"type\": \"path\", \"url\": \"$work/starter\", \"options\": {\"symlink\": false}}"

cd app
grep -Eq '^APP_SECRET=[0-9a-f]{32}$' .env.dev
composer test

port=8123
# In its own process group, as a command of a terminal: Ctrl+C stops the group. macOS has no setsid.
if command -v setsid >/dev/null; then
    setsid php bin/dev "$port" &
else
    perl -e 'setpgrp(0, 0); exec @ARGV or die $!' php bin/dev "$port" &
fi

server=$!
url="http://127.0.0.1:$port"

for _ in $(seq 60); do
    if curl -fs "$url/" -o page.html; then
        break
    fi

    sleep 1
done

grep -q 'Your Phem app is running' page.html
curl -fs "$url$(grep -o '/assets/styles/app-[^"]*\.css' page.html | head -n 1)" | grep -q 'text-4xl'
curl -fs "$url$(grep -o '/assets/app-[^"]*\.js' page.html | head -n 1)" >/dev/null

kill -- "-$server"
wait "$server" || true
server=
for _ in $(seq 20); do
    if ! curl -fs "$url/" -o /dev/null; then
        echo "The starter app works."
        exit 0
    fi

    sleep 1
done

echo "The server still runs after a stop of bin/dev." >&2
exit 1
