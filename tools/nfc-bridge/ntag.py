"""NDEF / NTAG21x : encodage URI, analyse CC, verrous, modèle (miroir de app/Services/Nfc/NfcNdef.php)."""
from __future__ import annotations

import hashlib
import re

PREFIXES = [(0x02, 'https://www.'), (0x01, 'http://www.'), (0x04, 'https://'), (0x03, 'http://'), (0x05, 'tel:'), (0x06, 'mailto:')]
PREFIX_BY_CODE = {c: p for c, p in PREFIXES}
CC_MODELS = {0x12: ('ntag213', 144), 0x3E: ('ntag215', 496), 0x6D: ('ntag216', 872)}
VERSION_MODELS = {0x0F: 'ntag213', 0x11: 'ntag215', 0x13: 'ntag216'}
USER_START_PAGE = 4


def encode_uri(uri: str) -> bytes:
    """TLV NDEF (03 L … FE) contenant un seul enregistrement URI, complété à un multiple de 4 octets."""
    code, rest = 0x00, uri
    for c, p in PREFIXES:
        if uri.startswith(p):
            code, rest = c, uri[len(p):]
            break
    payload = bytes([code]) + rest.encode('utf-8')
    pl = len(payload)
    if pl < 256:
        record = bytes([0xD1, 0x01, pl]) + b'U' + payload
    else:
        record = bytes([0xC1, 0x01]) + pl.to_bytes(4, 'big') + b'U' + payload
    rl = len(record)
    tlv = (bytes([0x03, rl]) if rl < 0xFF else bytes([0x03, 0xFF]) + rl.to_bytes(2, 'big')) + record
    data = tlv + b'\xFE'
    data += b'\x00' * ((4 - len(data) % 4) % 4)
    return data


def decode_uri(data: bytes) -> tuple[str | None, str | None]:
    """Première URI NDEF des octets lus à partir de la page 4 → (uri, erreur)."""
    i, n = 0, len(data)
    while i < n:
        t = data[i]
        if t == 0x00:
            i += 1
            continue
        if t == 0xFE:
            return None, 'no_ndef'
        if i + 1 >= n:
            return None, 'truncated'
        ln, off = data[i + 1], i + 2
        if ln == 0xFF:
            if i + 3 >= n:
                return None, 'truncated'
            ln, off = int.from_bytes(data[i + 2:i + 4], 'big'), i + 4
        if t != 0x03:
            i = off + ln
            continue
        if off + ln > n or ln < 4:
            return None, 'truncated'
        rec = data[off:off + ln]
        h = rec[0]
        if h & 0x07 != 0x01:
            return None, 'not_well_known'
        type_len, sr, il, p = rec[1], bool(h & 0x10), bool(h & 0x08), 2
        if sr:
            plen = rec[p]
            p += 1
        else:
            plen = int.from_bytes(rec[p:p + 4], 'big')
            p += 4
        id_len = 0
        if il:
            id_len = rec[p]
            p += 1
        rtype = rec[p:p + type_len]
        p += type_len + id_len
        if rtype != b'U':
            return None, 'not_uri'
        payload = rec[p:p + plen]
        if len(payload) != plen or plen < 1:
            return None, 'truncated'
        prefix = PREFIX_BY_CODE.get(payload[0], '' if payload[0] == 0 else None)
        if prefix is None:
            return None, 'unsupported_prefix'
        try:
            return prefix + payload[1:].decode('utf-8'), None
        except UnicodeDecodeError:
            return None, 'encoding'
    return None, 'no_ndef'


def parse_cc(cc: bytes) -> dict:
    if len(cc) != 4:
        return {'model': None, 'data_bytes': 0, 'writable': False, 'ndef': False}
    magic = cc[0] == 0xE1
    m = CC_MODELS.get(cc[2])
    return {'model': m[0] if m else None, 'data_bytes': m[1] if m else cc[2] * 8, 'writable': magic and (cc[3] & 0x0F) == 0, 'ndef': magic and (cc[1] >> 4) == 1}


def model_from_version(v: bytes) -> str | None:
    if len(v) != 8 or v[1] != 0x04 or v[2] != 0x04:
        return None
    return VERSION_MODELS.get(v[6])


def static_locked(page2: bytes) -> bool:
    return len(page2) == 4 and (page2[2] != 0 or page2[3] != 0)


def normalize_uid(uid: str) -> str | None:
    u = re.sub(r'[^0-9A-Fa-f]', '', uid).upper()
    return u if len(u) in (8, 14, 20) else None


def pages(data: bytes) -> list[bytes]:
    if len(data) % 4:
        raise ValueError('longueur non multiple de 4')
    return [data[i:i + 4] for i in range(0, len(data), 4)]


def sha256(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()
