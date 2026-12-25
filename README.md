# Palworld

Everything a Palworld server needs, on one page: every setting as a form, players and bans, worlds with a way back, events, planned restarts, a watch on
memory, versions and mods.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The overview of a Palworld server: players, frame rate, memory and what needs attention](art/page.webp)

This is not an official tool. It has nothing to do with Pocketpair, the makers of the game.

## What you get

A page "Palworld" on every server that runs the game:

- **Overview.** Running or not, who is on, frame rate, memory, the day in the game, and in sentences what deserves a look: too little memory, a weak
  admin password, a setting that waits for the next start, a world whose own rules win over yours. Restart with warnings, save, speak to everybody.
- **Settings.** All settings of the game, with a search, limits and plain explanations. Five ready sets (relaxed, normal, hard, players against
  players, light on the server). You see every change before it is written, and the file before it can come back.
- **Players.** Who is on, with level, ping and number of buildings, and who was here before. Kick, ban, unban, also by number.
- **Worlds.** Copies you can put back or take home, the game's own backups, a new world beside the old one, and a world from another host or from a
  game with friends, checked before it is used: an archive that is cut, holds links or would write beside its folder is refused.
- **Mods**, for servers that run the Windows program. The Linux program loads none, and the page says so.
- **Version.** Which one runs, which is out and what changed, and an update that makes a copy first.
- **Events and restarts.** Other rates for a weekend that go back by themselves, restarts at fixed times, and a watch on memory that warns the
  players and restarts at the limit you choose.

A setting that comes with a new version of the game appears by itself, under its own name: the list is read from the game's own file.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Every feature in pictures

### See how the server is doing

Players, frame rate, memory and the version stand on top. Below is what needs attention, each with a button that leads there.

![Overview with players online, frame rate, memory and quick actions](art/page.webp)

### Change the settings

Search by name or by what a setting does. Where the name does not say it all there is an explanation, and you see the limits and the value the
game comes with. Of some settings the makers say nothing: those stand under their own name in a group of their own.

![Settings with ready sets, a search and the group Server](art/settings.webp)

### See every change before it is written

A ready set only fills in the form. Nothing is written until you have seen what was and what will be. Then choose: restart now with warnings, or at
the next start.

![Dialog listing each setting with its new and its old value](art/changes.webp)

### Look after the players

Who is on, who was here before, and who is banned.

![Players online with level and ping, players from before and bans](art/players.webp)

### Copy a world and go back

Copies made by hand, before restarts and before updates, and the backups the game makes itself. What is replaced becomes a copy too.

![The world in use, copies and the backups of the game](art/worlds.webp)

### Keep up with new versions

What runs, what is out, and what the makers write about it.

![The running version, the newest one and the list of versions](art/version.webp)

### Double experience for a weekend

Choose the rates and how long. At the end they go back by themselves; what somebody changed meanwhile stays.

![Dialog for an event with rates, begin and end](art/event.webp)

### Restart by itself, before memory runs out

Fixed times with warnings, and a limit for memory. The chart shows how it grew.

![Planned restarts and the watch on memory with its chart](art/restarts.webp)

### Restart with warnings

The players read in the game how many minutes are left. Nobody waits when nobody plays.

![Dialog to restart with a warning time and a message](art/restart.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same overview in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## Install

    byp install https://github.com/byteprinthq/palworld

You need Pterodactyl v2 and [byp](https://github.com/byteprinthq/byteprint). Without byp: take the `.byp` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/byteprinthq/languages) is installed.

## How the page talks to the game

The game has an interface for the web, which its makers say must never be open to the internet. So no port is opened. With one click on Connect, a small
script (`door/door.sh`) starts together with the server, inside of it. It takes requests of the panel from a folder of the server, asks the game on its
own machine, and puts the answer back. For this a fixed piece is put in front of the start command; Disconnect takes it away again.

Without it the page still does settings, worlds, versions, events and restarts. Messages then go through the console, where the game takes only one
word in plain Latin letters, so the page joins the words with underscores and leaves other letters out.

The game writes its settings file itself when it stops. A change made while it runs would be lost, so it is written between stop and start, or kept
aside until the next start. The new file is written beside the old one, read again and only then moved into place: a full disk leaves the old one whole.

## Outside calls

The panel asks `api.steampowered.com` for the news of the game, at most once an hour, to know the newest version. Nothing about your servers is sent, and
it can be switched off. The browser asks nobody.

## Settings

Admin, Extensions, Palworld:

| Setting | At the start | |
| --- | --- | --- |
| Eggs of the game | empty | Empty: recognised by themselves |
| People may connect the page to their game | on | Off: only administrators may |
| Ask Steam for the newest version | on | |
| Safety copies kept | 10 | Copies made before restarts and updates. Those made by hand are never cleared away |

## Rights

| Right | |
| --- | --- |
| `ext.palworld.view` | See the page and the overview |
| `ext.palworld.settings` | Settings, events, the connection to the game |
| `ext.palworld.players` | See players, kick, ban, speak to everybody |
| `ext.palworld.worlds` | Copy, put back, choose, upload and delete worlds |
| `ext.palworld.mods` | Add, switch and delete mods. They can do anything the server can do |
| `ext.palworld.restart` | Restart, planned restarts, the watch on memory, updates |

On top of these a person needs the rights of the panel for what is touched: files, console, power, startup. Connecting changes the start command, so it
takes the right for that too. A planned job checks all of them again before it does anything, and a planned event also asks Plans again. The end of an
event is the exception: if the person who began it is gone or may no longer, the rates go back in the name of the server's owner.

## With Plans and Zrzur Bot

`plans.json`: open on `palworld`; limits for the number of copies, and whether events and mods are allowed. Without Plans, no limits.

With the extension Zrzur Bot, people can hear when a restart is coming or failed, when memory is high, and when an event begins or ends.

## What the game does not allow

- **No list of who may join.** The game has a password and bans, no list of allowed people.
- **No mods on Linux.** Only the Windows program of the server loads them.
- **The host of a game with friends starts anew.** The game keeps the host's character under another number, which a server does not know. All others keep theirs.
- **A world can carry rules of its own** (`WorldOption.sav`), which win over the settings. The page says so, and leaves the file out when it takes a world in.
- **Settings need a restart.** The game reads them only when it starts.
- **Memory grows while it runs.** The makers recommend 16 GB. A restart is the only cure.

## Limits, said openly

**Tried with the real game** (version 1.1.1 for Linux, the usual egg, nobody playing): connecting and disconnecting, the state of the game, saving, a
message to everybody, ban and unban by number, settings with a restart and at the next start, copies, the game's own backups, a new world, a world from
an archive, an event from begin to end, a planned restart and an update.

**Tried with a pretended game** (`tests/game.py`, which answers as the real one was seen to): players online, kicking, warnings while people play, mods,
the watch on memory, full disks, files that are cut, and nonsense from the game's interface.

**Not tried:**

- Real people on the server, from Steam or a console. The shape of their entries is taken from the makers' documentation.
- The Windows program and its mods. The page follows the documentation of the game.
- A world from a real game with friends, and one from another host. An archive of a world of our own was taken in.
- Weeks of growth in memory. The watch was tried with a limit that was reached at once.

Other limits:

- Without Connect the page knows who plays only if the start command of the egg uses `rcon`. The makers say that way will go one day.
- A name for the server with commas or brackets, or with a quote, is refused where the egg's helper or the game would cut it.
- Going back to an older version is not offered: a world played in a newer one cannot be trusted there.
- Moving the host's character of a game with friends needs tools that rewrite saved files. This page does not.

## Remove it

    byp remove palworld

Press Disconnect first on servers that are connected. If you forget it, they still start, and the small helper keeps running beside the game until
you delete `.palworld/door.sh` and take `[ -f .palworld/door.sh ] && bash .palworld/door.sh;` out of the start command.

Removing it also clears its tables in the panel's database: who was seen playing, planned restarts and events, and the list of past work. If you
switched it off first, they stay, for the next time you install it.

The world and the settings of the game stay as they are. The folder `.palworld` in the server's files stays too, with the copies of worlds and
settings this page made. Delete it when you no longer need them.

## Tests

    bash tests/run.sh byteprint-live1        words, units, then every route on a real panel and node with a pretended game

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com/), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
