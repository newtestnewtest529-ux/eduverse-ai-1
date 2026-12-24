#!/bin/sh

interval=${EDUVERSE_REMINDER_INTERVAL_SECONDS:-60}
case "$interval" in
  ''|*[!0-9]*) interval=60 ;;
  *) if ! [ "$interval" -ge 1 ] 2>/dev/null; then interval=60; fi ;;
esac

child=''
trap 'if [ -n "$child" ]; then kill "$child" 2>/dev/null || true; fi; exit 0' TERM INT
while true; do
  php spark agenda:dispatch-email &
  child=$!
  if ! wait "$child"; then printf '%s\n' 'Agenda email scan failed.' >&2; fi
  php spark push:dispatch &
  child=$!
  if ! wait "$child"; then printf '%s\n' 'Push reminder scan failed.' >&2; fi
  sleep "$interval" &
  child=$!
  wait "$child"
  child=''
done
