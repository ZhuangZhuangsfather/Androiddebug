#!/bin/sh
set -e
dir="${1:-.}"
cd "$dir"
find . -maxdepth 1 -type f -name '*.wav' | while read -r f; do
size=$(wc -c < "$f")
if [ "$size" -gt 92160 ]; then
dd if="$f" of="$f.tmp" bs=1 count=92160 2>/dev/null
printf '\x24\x68\x01\x00' | dd of="$f.tmp" bs=1 seek=4 count=4 conv=notrunc 2>/dev/null
printf '\x14\x68\x01\x00' | dd of="$f.tmp" bs=1 seek=40 count=4 conv=notrunc 2>/dev/null
mv "$f.tmp" "$f"
fi
done