"""Local-only HTTP concurrency test. Uses fresh disposable SQLite data and real PHP workers."""
import concurrent.futures as futures
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import secrets
import socket
import sqlite3
import subprocess
import tempfile
import threading
import time
import urllib.request
import uuid

ROOT = Path(__file__).resolve().parents[1]
USERS, WORKERS, SIZE = 20, 4, 50
UTC = dt.timezone.utc


def run(folder):
    db = Path(folder) / 'load.sqlite'
    db.touch()
    env = dict(os.environ, APP_ENV='testing', APP_DEBUG='false', DB_CONNECTION='sqlite',
               DB_DATABASE=str(db), DB_URL='', DB_BUSY_TIMEOUT='10000',
               APP_CONFIG_CACHE=str(Path(folder) / 'config.php'),
               CACHE_STORE='database', SESSION_DRIVER='database', BROADCAST_CONNECTION='null',
               QUEUE_CONNECTION='sync', MAIL_MAILER='array', EARN_STATUS_EMAIL='false',
               LOG_CHANNEL='stderr', POSTGIS_ENABLED='false')
    subprocess.run(['php', 'artisan', 'migrate', '--quiet'], cwd=ROOT, env=env, check=True)
    conn = sqlite3.connect(db)
    conn.execute('PRAGMA journal_mode=WAL')
    tokens = [secrets.token_hex(32) for _ in range(USERS)]
    for i, token in enumerate(tokens, 1):
        conn.execute("INSERT INTO users(id,name,email,password,role,district) VALUES(?,?,?,?,'community','Gulu')",
                     (i, f'Test {i}', f'{i}@example.invalid', secrets.token_hex(32)))
        conn.execute('INSERT INTO field_tokens(user_id,digest,expires_at) VALUES(?,?,datetime("now","+1 hour"))',
                     (i, hashlib.sha256(token.encode()).hexdigest()))
    conn.commit()
    servers = []
    ports = []
    gate = threading.Barrier(USERS, timeout=40)
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))

    def client(index):
        trip = str(uuid.uuid4())
        now = dt.datetime.now(UTC)-dt.timedelta(hours=1)
        points = [dict(trip=trip, latitude=2.7+i/100000, longitude=32.3, accuracy=5,
                       captured_at=(now+dt.timedelta(seconds=i)).isoformat(timespec='milliseconds').replace('+00:00','Z'))
                  for i in range(SIZE)]
        times = []
        gate.wait()
        for step, path in enumerate(['fixes', 'fixes', 'bootstrap']):
            port = ports[(index+step) % WORKERS]
            url = f'http://127.0.0.1:{port}/api/v1/field/{path}'
            req = urllib.request.Request(url, json.dumps({'points': points}).encode() if step<2 else None,
                    {'Accept':'application/json','Content-Type':'application/json','Authorization':'Bearer '+tokens[index]})
            start = time.perf_counter()
            with opener.open(req, timeout=60) as response:
                data = response.read()
                assert response.status == (204 if step<2 else 200)
                if step==2:
                    assert json.loads(data)['user']['id']==index+1
            times.append((time.perf_counter()-start)*1000)
        return times

    try:
        for _ in range(WORKERS):
            with socket.socket() as s:
                s.bind(('127.0.0.1',0))
                port=s.getsockname()[1]
            proc=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public'],cwd=ROOT,env=env,
                                   stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,
                                   creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
            servers.append(proc)
            for _ in range(100):
                if proc.poll() is not None:
                    raise RuntimeError('Test worker did not start')
                try:
                    with socket.create_connection(('127.0.0.1',port),timeout=.2):
                        break
                except OSError:
                    time.sleep(.1)
            else:
                raise TimeoutError('Worker not ready')
            ports.append(port)
        start=time.perf_counter()
        with futures.ThreadPoolExecutor(max_workers=USERS) as pool:
            results=list(pool.map(client,range(USERS)))
        print(f'{USERS} users, {WORKERS} workers, {USERS*3} requests in {time.perf_counter()-start:.2f}s')
        for label, values in zip(['sync','retry','bootstrap'],zip(*results)):
            print(f'{label}: p95 {sorted(values)[18]:.1f} ms, max {max(values):.1f} ms')
        rows=conn.execute('SELECT user_id,count(*) FROM field_fixes GROUP BY user_id ORDER BY user_id').fetchall()
        assert rows==[(i,SIZE) for i in range(1,USERS+1)]
        print(f'{USERS*SIZE} distinct fixes, all owners verified, no duplicates')

        # Race the same new batch across different workers before any acknowledgement.
        race = threading.Barrier(WORKERS, timeout=20)
        trip = str(uuid.uuid4())
        start = dt.datetime.now(UTC) - dt.timedelta(minutes=5)
        points = [dict(trip=trip, latitude=2.7+i/100000, longitude=32.3, accuracy=6.5,
                       captured_at=(start+dt.timedelta(seconds=i)).isoformat(timespec='milliseconds').replace('+00:00','Z'))
                  for i in range(100)]
        payload = json.dumps({'points': points}).encode()

        def retry(port):
            req = urllib.request.Request(f'http://127.0.0.1:{port}/api/v1/field/fixes', payload,
                  {'Accept':'application/json','Content-Type':'application/json','Authorization':'Bearer '+tokens[0]})
            race.wait()
            with opener.open(req,timeout=60) as response:
                return response.status

        with futures.ThreadPoolExecutor(max_workers=WORKERS) as pool:
            assert list(pool.map(retry, ports)) == [204]*WORKERS
        received = conn.execute('SELECT user_id,captured_at,latitude,longitude,accuracy FROM field_fixes WHERE trip=? ORDER BY captured_at',(trip,)).fetchall()
        assert len(received)==len(points)
        for row,point in zip(received,points):
            assert row[:2]==(1,point['captured_at'])
            assert all(abs(row[k]-point[field])<1e-9 for k,field in enumerate(['latitude','longitude','accuracy'],2))
        print(f'{WORKERS} concurrent copies of 100 new fixes yielded exactly 100 matching records')

    finally:
        conn.close()
        for proc in servers:
            proc.terminate()
            proc.wait(timeout=10)


if __name__=='__main__':
    with tempfile.TemporaryDirectory(dir=ROOT/'storage') as folder:
        run(folder)
