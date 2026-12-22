#!/bin/sh
# รันทุกชุดพร้อมกัน: sh tests/run.sh
cd "$(dirname "$0")" || exit 1
PHP=${PHP:-/c/xampp/php/php.exe}
pids=
for t in *_test.php; do "$PHP" "$t" & pids="$pids $!"; done
fail=0
for p in $pids; do wait "$p" || fail=1; done
exit $fail
