#!/usr/bin/env bash
# Put here by the extension "Palworld" of this panel, made by Zrzur (https://zrzur.com/). It runs inside the server, right before the game.
# 1. Settings that were saved for the next start take their place, because the game writes its own over the file when it stops.
# 2. Questions of the panel are handed to the game's own interface on 127.0.0.1, so that no port has to be opened for it.
# Take the first words out of the start command and delete this folder, and nothing of it is left.
cd "$(dirname "$0")/.." || exit 0
ours=.palworld
for one in LinuxServer WindowsServer; do
  file=Pal/Saved/Config/$one/PalWorldSettings.ini
  if [ -s "$ours/next/$file" ]; then
    mkdir -p "$(dirname "$file")" "$ours/settings"
    [ -s "$file" ] && cp "$file" "$ours/settings/$(date -u +%Y-%m-%d_%H-%M-%S)-start.ini"
    mv -f "$ours/next/$file" "$file"
  fi
done
command -v curl >/dev/null 2>&1 || exit 0
(
  mkdir -p "$ours/door" && rm -f "$ours"/door/*
  while sleep 0.4; do
    for ask in "$ours"/door/*.ask; do
      [ -f "$ask" ] || continue
      text=$(cat "$ask")
      # The last line says that all of it has arrived.
      case "$text" in *"# end") ;; *) continue ;; esac
      rm -f "$ask"
      answer=${ask%.ask}
      printf '%s\n' "$text" | curl -q -s -K - > "$answer.part"
      printf '\nexit %s\n' "$?" >> "$answer.part"
      mv -f "$answer.part" "$answer.out"
    done
  done
) </dev/null >/dev/null 2>&1 &
exit 0
