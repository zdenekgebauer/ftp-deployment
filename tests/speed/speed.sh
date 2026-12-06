#!/bin/sh
# Builds deployment.phar from the working tree and measures deployments with it, see readme.md.
# Usage: ./speed.sh [--no-build | --build-only] [run.php options]
set -eu
dir=$(cd "$(dirname "$0")" && pwd)

mode=${1:-}
case "$mode" in --no-build | --build-only) shift ;; esac
if [ "$mode" != --no-build ]; then
	"$dir/../../build-phar.sh" "$dir/deployment.phar"
	desc=$(git -C "$dir" describe --always --dirty)
	# builds from different uncommitted changes must not share one name in results.csv
	case "$desc" in *-dirty) desc="$desc-$(git -C "$dir" diff HEAD -- :/src | git hash-object --stdin | cut -c1-7)" ;; esac
	echo "$desc" > "$dir/deployment.phar.txt"
fi
[ "$mode" = --build-only ] && exit 0
exec php "$dir/run.php" "$@"
