#!/bin/sh

interval=${EDUVERSE_EXAM_INTERVAL_SECONDS:-30}
case "$interval" in
  ''|*[!0-9]*) interval=30 ;;
  *) if ! [ "$interval" -ge 1 ] 2>/dev/null; then interval=30; fi ;;
esac

child=''
trap 'if [ -n "$child" ]; then kill "$child" 2>/dev/null || true; fi; exit 0' TERM INT
while true; do
  php spark assessments:finalize-expired &
  child=$!
  if ! wait "$child"; then printf '%s\n' 'Assessment expiry scan failed. The worker will retry.' >&2; fi
  sleep "$interval" &
  child=$!
  wait "$child"
  child=''
done
