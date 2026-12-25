"""Pretends to be a Palworld server: reads its settings at the start, answers its REST interface, and writes its own settings over the file when it stops.
How it behaves was seen on the real server (v1.1.1): see README, "What was tried"."""
import base64, json, os, re, struct, sys, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

SAVED = 'Pal/Saved'
INI = SAVED + '/Config/LinuxServer/PalWorldSettings.ini'
USER = SAVED + '/Config/LinuxServer/GameUserSettings.ini'
WORLDS = SAVED + '/SaveGames/0'
BANS = SAVED + '/SaveGames/banlist.txt'


def read(path):
    try:
        with open(path, encoding='utf8') as file:
            return file.read()
    except OSError:
        return ''


def write(path, text):
    os.makedirs(os.path.dirname(path) or '.', exist_ok=True)
    with open(path, 'wb' if isinstance(text, bytes) else 'w', **({} if isinstance(text, bytes) else {'encoding': 'utf8'})) as file:
        file.write(text)


def note(line):
    with open('told.txt', 'a', encoding='utf8') as file:
        file.write(line + '\n')


def saved(body):
    return struct.pack('<II', len(body) * 2, len(body)) + b'PlM1' + body


ini = read(INI)
if 'OptionSettings' not in ini:
    ini = '\n'.join(line for line in read('DefaultPalWorldSettings.ini').split('\n') if not line.startswith(';'))
user = read(USER)
world = re.search(r'DedicatedServerName=(\w+)', user)
if world:
    world = world[1]
else:
    world = os.urandom(16).hex().upper()
    user = '[/Script/Pal.PalGameLocalSettings]\nDedicatedServerName=' + world + '\n'
folder = f'{WORLDS}/{world}'


def value(name, usual=''):
    found = re.search(r'[(,]' + name + r'=("[^"]*"|\([^)]*\)|[^,)]*)', ini)
    return found[1].strip('"') if found else usual


def save():
    body = os.urandom(200)
    write(f'{folder}/Level.sav', saved(body))
    write(f'{folder}/LevelMeta.sav', saved(b'meta'))
    old = time.strftime(f'{folder}/backup/world/%Y.%m.%d-%H.%M.%S', time.gmtime())
    write(old + '/Level.sav', saved(body))
    os.makedirs(old + '/Players', exist_ok=True)


if not os.path.exists(f'{folder}/Level.sav'):
    os.makedirs(f'{folder}/Players', exist_ok=True)
    save()
    write(f'{folder}/Players/{"A" * 32}.sav', saved(b'someone'))


def leave():
    save()
    write(INI, ini)
    write(USER, user)
    note('left')
    os._exit(0)


class Answer(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def give(self, status, body=''):
        raw = body.encode() if isinstance(body, str) else json.dumps(body).encode()
        self.send_response(status)
        self.send_header('Content-Length', str(len(raw)))
        self.end_headers()
        self.wfile.write(raw)

    def allowed(self):
        want = 'Basic ' + base64.b64encode(f'admin:{value("AdminPassword")}'.encode()).decode()
        if value('AdminPassword') and self.headers.get('Authorization') == want:
            return True
        self.give(401, 'Unauthorized')
        return False

    def do_GET(self):
        if not self.allowed():
            return
        nonsense = read('nonsense')
        if nonsense:
            return self.give(200, nonsense)
        what = self.path.removeprefix('/v1/api/')
        players = json.loads(read('players.json') or '[]')
        if what == 'info':
            return self.give(200, {'version': 'v1.1.1.106792', 'servername': value('ServerName'), 'description': '', 'worldguid': world})
        if what == 'metrics':
            return self.give(200, {'currentplayernum': len(players), 'serverfps': int(read('fps') or 60), 'serverframetime': 16.6, 'days': 3, 'maxplayernum': int(value('ServerPlayerMaxNum', '32')), 'basecampnum': 2, 'uptime': 90})
        if what == 'players':
            return self.give(200, {'players': players})
        self.give(404)

    def do_POST(self):
        if not self.allowed():
            return
        what = self.path.removeprefix('/v1/api/')
        body = json.loads(self.rfile.read(int(self.headers.get('Content-Length') or 0)) or '{}')
        note(what + ' ' + json.dumps(body, ensure_ascii=False))
        players = [one for one in json.loads(read('players.json') or '[]') if isinstance(one, dict)]
        if what == 'save':
            save()
        elif what == 'announce' and not body.get('message'):
            return self.give(400, 'Bad Request')
        elif what in ('kick', 'ban'):
            if what == 'kick' and body['userid'] not in [one.get('userId') for one in players]:
                return self.give(400, 'Bad Request')
            if what == 'ban':
                write(BANS, read(BANS) + body['userid'] + ',' + 'A' * 32 + '\n')
            write('players.json', json.dumps([one for one in players if one.get('userId') != body['userid']]))
        elif what == 'unban':
            write(BANS, ''.join(line + '\n' for line in read(BANS).split('\n') if line and not line.startswith(body['userid'] + ',')))
        elif what == 'shutdown':
            self.give(200, 'OK')
            return threading.Timer(1, leave).start()
        self.give(200, 'OK')


if value('RESTAPIEnabled') == 'True':
    threading.Thread(target=ThreadingHTTPServer(('0.0.0.0', int(value('RESTAPIPort', '8212'))), Answer).serve_forever, daemon=True).start()
note('started ' + value('ExpRate') + ' ' + world)
print('Running Palworld dedicated server on :8211', flush=True)
for line in sys.stdin:
    if line.strip() == 'stop':
        # "deaf": the way of the egg does nothing any more.
        if read('deaf'):
            note('deaf')
            continue
        leave()
while True:
    time.sleep(60)
