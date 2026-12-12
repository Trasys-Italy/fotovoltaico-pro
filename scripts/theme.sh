#!/bin/sh
set -eu
rev=3158cf658d1e5f4f1b9cc21dbb043f41d872c09b
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
git clone --no-checkout https://github.com/edomea/upakk.git "$tmp/upakk"
git -C "$tmp/upakk" archive "$rev:tps/themes/tps-base" > "$tmp/theme.tar"
mkdir -p .tps-master/theme
tar xf "$tmp/theme.tar" -C .tps-master/theme
