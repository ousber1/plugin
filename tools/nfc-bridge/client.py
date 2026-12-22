"""Client HTTPS signé de l'API du pont (HMAC-SHA256, horodatage, nonce unique). Aucune dépendance externe."""
from __future__ import annotations

import hashlib
import hmac
import json
import os
import ssl
import time
import urllib.error
import urllib.parse
import urllib.request

PROTOCOL = 'v1'
LOCAL_HOSTS = {'127.0.0.1', 'localhost', '::1'}


class ApiError(Exception):
    def __init__(self, status: int, code: str, message: str):
        super().__init__('%s (%s, HTTP %d)' % (message, code, status))
        self.status, self.code = status, code


def canonical(method: str, path: str, ts: str, nonce: str, body: bytes) -> str:
    return '\n'.join([PROTOCOL, method.upper(), '/' + path.lstrip('/'), ts, nonce, hashlib.sha256(body).hexdigest()])


def sign(secret: str, method: str, path: str, ts: str, nonce: str, body: bytes) -> str:
    return hmac.new(secret.encode(), canonical(method, path, ts, nonce, body).encode(), hashlib.sha256).hexdigest()


class BridgeClient:
    def __init__(self, base_url: str, key_id: str, secret: str, ca_file: str | None = None, timeout: float = 20):
        u = urllib.parse.urlparse(base_url)
        if u.scheme != 'https' and u.hostname not in LOCAL_HOSTS:
            raise ValueError('HTTPS obligatoire (http:// accepté seulement pour un serveur local)')
        self.base = base_url.rstrip('/')
        self.key_id, self.secret, self.timeout = key_id, secret, timeout
        self.ctx = ssl.create_default_context(cafile=ca_file) if u.scheme == 'https' else None
        # Serveur local : jamais via un proxy HTTP du système
        handlers = [urllib.request.ProxyHandler({})] if u.hostname in LOCAL_HOSTS else []
        if self.ctx is not None:
            handlers.append(urllib.request.HTTPSHandler(context=self.ctx))
        self.opener = urllib.request.build_opener(*handlers)

    def post(self, action: str, payload: dict | None = None) -> dict:
        path = 'api/nfc/bridge/' + action
        body = json.dumps(payload or {}, separators=(',', ':')).encode()
        ts, nonce = str(int(time.time())), os.urandom(16).hex()
        req = urllib.request.Request(self.base + '/' + path, data=body, method='POST', headers={
            'Content-Type': 'application/json', 'Accept': 'application/json', 'User-Agent': 'HOC-NFC-Bridge/1.0',
            'X-NFC-Key': self.key_id, 'X-NFC-Time': ts, 'X-NFC-Nonce': nonce,
            'X-NFC-Signature': sign(self.secret, 'POST', path, ts, nonce, body)})
        try:
            with self.opener.open(req, timeout=self.timeout) as r:
                return json.loads(r.read().decode() or '{}')
        except urllib.error.HTTPError as e:
            try:
                d = json.loads(e.read().decode() or '{}')
            except ValueError:
                d = {}
            raise ApiError(e.code, d.get('code', 'http_error'), d.get('message', str(e))) from e
