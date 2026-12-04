"""
Online-Handbuch auf den Webspace laden (nahtlos.indranet.at).

    python docs/handbuch-online/bauen.py          # bauen (ohne --entwurf, also ohne noindex)
    python tools/handbuch/hochladen.py            # website/handbuch/ -> web/nahtlos/handbuch/

    python docs/handbuch-online/bauen.py --entwurf
    python tools/handbuch/hochladen.py --entwurf  # Vorschau -> web/nahtlos/entwurf/handbuch/

Der Zielordner wird vorher geleert. Zugang wie beim Demo-Abgleich (tools/demo/webspace_aktualisieren.zugang()).
"""
import os, posixpath, sys
import paramiko

sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'demo'))
import webspace_aktualisieren as w

ENTWURF = '--entwurf' in sys.argv
ZIEL = 'web/nahtlos/entwurf/handbuch' if ENTWURF else 'web/nahtlos/handbuch'
QUELLE = os.path.join(os.path.dirname(__file__), '..', '..', 'website', 'handbuch')

index = open(os.path.join(QUELLE, 'index.html'), encoding='utf-8').read()
if not ENTWURF and 'noindex' in index:
    sys.exit('website/handbuch ist als Entwurf gebaut (noindex) – erst ohne --entwurf bauen.')

_, ssh = w.zugang()
c = paramiko.SSHClient()
c.set_missing_host_key_policy(paramiko.AutoAddPolicy())
c.connect(ssh['host'], 22, ssh['user'], ssh['pw'], timeout=20, look_for_keys=False, allow_agent=False)
s = c.open_sftp()
c.exec_command(f'rm -rf {ZIEL}')[1].channel.recv_exit_status()
n = 0
for wurzel, _ordner, dateien in os.walk(QUELLE):
    rel = os.path.relpath(wurzel, QUELLE).replace(os.sep, '/')
    ziel = ZIEL if rel == '.' else posixpath.join(ZIEL, rel)
    try:
        s.mkdir(ziel)
    except IOError:
        pass
    for d in dateien:
        s.put(os.path.join(wurzel, d), posixpath.join(ziel, d))
        n += 1
print(f'{n} Dateien nach {ZIEL} hochgeladen.')
c.close()
