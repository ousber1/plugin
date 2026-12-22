#!/usr/bin/env python3
"""HO CREATIVE — pont NFC local.

Relie un lecteur NFC USB (PC/SC) du poste à la station de programmation du POS :
  1. demande la prochaine opération au serveur (requêtes signées) ;
  2. attend la carte, lit l'UID, GET_VERSION, verrous (page 2) et CC (page 3) ;
  3. écrit l'URI NDEF à partir de la page 4 (jamais de verrouillage) ;
  4. relit la mémoire et envoie les octets bruts : c'est le SERVEUR qui vérifie et décide.

  python bridge.py --config bridge.ini            lecteur PC/SC réel
  python bridge.py --config bridge.ini --demo     lecteur de DÉMONSTRATION (aucun matériel, jamais livrable)
  python bridge.py --list-readers
"""
from __future__ import annotations

import argparse
import configparser
import sys
import time

import ntag
from client import ApiError, BridgeClient
from hal import DemoReader, PcscReader, Reader, ReaderError

VERSION = '1.0.0'


def log(msg: str, demo: bool = False) -> None:
    print(time.strftime('%H:%M:%S') + (' [DÉMO] ' if demo else ' ') + msg, flush=True)


def read_header(r: Reader) -> dict:
    """Pages 0 à 3 : UID, verrous statiques (page 2), conteneur de capacité (page 3)."""
    head = r.read4(0)
    return {'lock': head[8:12], 'cc': head[12:16]}


def read_user(r: Reader, length: int) -> bytes:
    out = b''
    page = ntag.USER_START_PAGE
    while len(out) < length:
        out += r.read4(page)
        page += 4
    return out[:length]


def run_task(r: Reader, task: dict, tag_timeout: float) -> dict:
    """Exécute une opération sur la carte posée ; renvoie le rapport brut pour le serveur."""
    t0 = time.monotonic()
    rep: dict = {'programming_job_id': task['programming_job_id'], 'unit_id': task.get('unit_id')}
    try:
        uid = r.wait_for_tag(tag_timeout)
        if not uid:
            raise ReaderError('timeout', 'Aucune carte posée')
        rep['uid'] = uid
        ver = r.get_version()
        if ver:
            rep['version_hex'] = ver.hex().upper()
        h = read_header(r)
        rep['lock_hex'], rep['cc_hex'] = h['lock'].hex().upper(), h['cc'].hex().upper()
        if task['task'] == 'register':
            return rep
        cc = ntag.parse_cc(h['cc'])
        expected = bytes.fromhex(task['ndef_hex'])
        if task['task'] == 'program':
            if task.get('lock'):
                raise ReaderError('lock_refused', 'Le pont ne verrouille jamais une puce')
            if not cc['ndef']:
                # CC vierge : on n'écrit pas la page 3 (OTP, irréversible) — le serveur refuse la puce
                raise ReaderError('cc_not_formatted', 'Puce non formatée NDEF (CC absent)')
            if not cc['writable'] or ntag.static_locked(h['lock']):
                raise ReaderError('chip_locked', 'Puce en lecture seule')
            if len(expected) > cc['data_bytes']:
                raise ReaderError('capacity', 'URL trop longue pour cette puce')
            for i, p in enumerate(ntag.pages(expected)):
                r.write_page(ntag.USER_START_PAGE + i, p)
            rep['write_ok'] = True
        rep['readback_hex'] = read_user(r, len(expected)).hex().upper()
        if task.get('expected_uid') and task['expected_uid'] != uid:
            log('Attention : UID %s différent de la puce attendue %s' % (uid, task['expected_uid']), r.is_demo)
    except ReaderError as e:
        rep['error'] = {'code': e.code, 'message': str(e)}
    finally:
        rep['duration_ms'] = int((time.monotonic() - t0) * 1000)
    return rep


def loop(api: BridgeClient, r: Reader, once: bool, poll: float, tag_timeout: float) -> int:
    hello = api.post('hello', {'device_name': r.name, 'bridge_version': VERSION, 'mode': 'demo' if r.is_demo else 'pcsc'})
    log('Connecté au poste « %s » (%s)' % (hello['reader']['name'], r.name), r.is_demo)
    done = 0
    while True:
        task = api.post('next')
        if task.get('task') == 'idle':
            if once and (done or task.get('completed')):
                log('Tâche terminée.', r.is_demo)
                return 0
            if once and not done:
                log('Aucune tâche ouverte pour ce poste.', r.is_demo)
                return 0
            time.sleep(poll)
            continue
        if task['task'] == 'register':
            log('Enregistrement lot %s : posez une puce (%d restante(s))' % (task['batch'], task['remaining']), r.is_demo)
        else:
            log('%s carte n°%d (essai %d/%d) — %s : posez la carte' % ('Programmation' if task['task'] == 'program' else 'Vérification',
                task['unit_no'], task['attempt'], task['max_attempts'], task['url']), r.is_demo)
        rep = run_task(r, task, tag_timeout)
        res = api.post('report', rep)
        if res.get('ok'):
            log('OK — ' + res.get('message', ''), r.is_demo)
            done += 1
        else:
            log('ÉCHEC — %s : %s%s' % (res.get('code'), res.get('message'), ' (nouvel essai)' if res.get('retry') else ''), r.is_demo)
        if not r.wait_removal(30):
            log('Retirez la carte du lecteur.', r.is_demo)


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description='HO CREATIVE — pont NFC local')
    ap.add_argument('--config', default='bridge.ini')
    ap.add_argument('--demo', action='store_true', help='lecteur de démonstration (aucun matériel)')
    ap.add_argument('--demo-model', default='ntag213')
    ap.add_argument('--demo-fail-first', action='store_true', help='corrompt la première écriture (test de relecture)')
    ap.add_argument('--list-readers', action='store_true')
    ap.add_argument('--once', action='store_true', help='s\'arrête quand la tâche en cours est terminée')
    a = ap.parse_args(argv)
    if a.list_readers:
        try:
            from smartcard.System import readers  # type: ignore
        except ImportError:
            print('pyscard non installé : pip install pyscard')
            return 2
        for i, rd in enumerate(readers()):
            print(i, rd)
        return 0
    cfg = configparser.ConfigParser()
    if not cfg.read(a.config, encoding='utf-8'):
        print('Configuration introuvable : ' + a.config + ' (copiez bridge.ini.example)')
        return 2
    s = cfg['server']
    rd = cfg['reader'] if cfg.has_section('reader') else {}
    try:
        api = BridgeClient(s['url'], s['key_id'], s['secret'], s.get('ca_file') or None)
        reader: Reader = DemoReader(a.demo_model, a.demo_fail_first) if a.demo else PcscReader(int(rd.get('index', 0)), rd.get('name_filter', ''))
    except (ValueError, ReaderError, KeyError) as e:
        print('Erreur : %s' % e)
        return 2
    if reader.is_demo:
        print('=' * 70 + '\n  MODE DÉMONSTRATION — aucune puce réelle n\'est écrite.\n  Les cartes ainsi « programmées » ne passeront jamais le contrôle qualité.\n' + '=' * 70)
    try:
        return loop(api, reader, a.once, float(rd.get('poll_seconds', 1.5)), float(rd.get('tag_timeout', 60)))
    except ApiError as e:
        print('Serveur : %s' % e)
        return 1
    except KeyboardInterrupt:
        return 0
    finally:
        reader.close()


if __name__ == '__main__':
    sys.exit(main())
