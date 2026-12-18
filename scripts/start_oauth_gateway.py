"""Start the existing restricted localhost HTTPS gateway without changing PowerShell policy."""
from pathlib import Path
import hashlib
import json
import os
import socket
import subprocess
import time
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
HOME = Path(os.environ['LOCALAPPDATA']) / 'GiaDungSandbox'
PHP = ROOT.parents[1] / 'php/php.exe'
NGROK = HOME / 'bin/ngrok.exe'
CONFIG = Path(os.environ['LOCALAPPDATA']) / 'ngrok/ngrok.yml'
RUNTIME = HOME / 'runtime.json'
EXPECTED = '082f0336d62544eb8a8e48fb5d48ea9b4028f90a4e20d22e71f16c542875baca'
local = urllib.request.build_opener(urllib.request.ProxyHandler({}))


def read_status():
    with local.open('http://127.0.0.1:4040/api/tunnels', timeout=2) as response:
        return json.load(response).get('tunnels', [])


def save(entry, preview=None, tunnel=None):
    origin = entry['public_url']
    previous = json.loads(RUNTIME.read_text(encoding='utf-8-sig')) if RUNTIME.is_file() else {}
    previous.update(public_origin=origin, website_url=origin+'/web-ban-do-gia-dung/', preview_port=8097,
                    local_url='http://localhost/web-ban-do-gia-dung/')
    if preview:
        previous.update(preview_pid=preview.pid, ngrok_pid=tunnel.pid, started_at=time.strftime('%Y-%m-%dT%H:%M:%S'))
    temporary = RUNTIME.with_suffix('.tmp')
    temporary.write_text(json.dumps(previous, indent=2), encoding='utf-8')
    temporary.replace(RUNTIME)
    subprocess.run([str(PHP), str(ROOT/'scripts/sync_oauth_runtime.php'), str(RUNTIME)], cwd=ROOT, check=True)
    print('HTTPS gateway ready: '+origin)


def main():
    if not NGROK.is_file() or not CONFIG.is_file():
        raise RuntimeError('Missing the existing ngrok executable or private configuration.')
    if hashlib.sha256(NGROK.read_bytes()).hexdigest() != EXPECTED:
        raise RuntimeError('The installed ngrok executable differs from the reviewed version.')
    try:
        for entry in read_status():
            if entry.get('proto') == 'https' and entry.get('config', {}).get('addr') == 'http://127.0.0.1:8097':
                save(entry)
                return
    except OSError:
        pass
    for port in (8097, 4040):
        with socket.socket() as probe:
            if probe.connect_ex(('127.0.0.1', port)) == 0:
                raise RuntimeError(f'Port {port} is occupied. Existing processes were left running.')
    HOME.mkdir(parents=True, exist_ok=True)
    flags = getattr(subprocess, 'CREATE_NO_WINDOW', 0)
    with open(HOME/'preview-errors.log', 'a', encoding='utf-8') as preview_log, open(HOME/'ngrok-errors.log', 'w', encoding='utf-8') as tunnel_log:
        preview = subprocess.Popen([str(PHP), '-S', '127.0.0.1:8097', '-t', str(ROOT), str(ROOT/'scripts/sandbox_router.php')], cwd=ROOT, stdout=preview_log, stderr=preview_log, creationflags=flags)
        tunnel = None
        try:
            tunnel = subprocess.Popen([str(NGROK), 'http', 'http://127.0.0.1:8097', '--inspect=false', '--config='+str(CONFIG), '--log='+str(HOME/'ngrok.log'), '--log-format=json'], cwd=HOME, stdout=tunnel_log, stderr=tunnel_log, creationflags=flags)
            for _ in range(40):
                if tunnel.poll() is not None:
                    raise RuntimeError('ngrok could not connect. See the private ngrok-errors.log for the provider error.')
                try:
                    for entry in read_status():
                        if entry.get('proto') == 'https' and entry.get('config', {}).get('addr') == 'http://127.0.0.1:8097':
                            save(entry, preview, tunnel)
                            return
                except OSError:
                    pass
                time.sleep(.5)
            raise RuntimeError('ngrok did not provide an HTTPS endpoint in time.')
        except BaseException:
            if tunnel and tunnel.poll() is None:
                tunnel.terminate()
            if preview.poll() is None:
                preview.terminate()
            raise


if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print(str(error))
        raise SystemExit(1)
