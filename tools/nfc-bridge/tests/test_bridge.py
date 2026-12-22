"""Tests unitaires du pont (sans matériel) : parité NDEF / signature avec le serveur PHP, opération démo."""
import os
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

import ntag  # noqa: E402
from bridge import run_task  # noqa: E402
from client import BridgeClient, sign  # noqa: E402
from hal import DemoReader  # noqa: E402

# Vecteurs produits par app/Services/Nfc/NfcNdef::encodeUri (PHP)
VECTORS = {
    'https://card.hocreative.shop/p/AbCdEfGh23456789': '032CD101285504636172642E686F63726561746976652E73686F702F702F41624364456647683233343536373839FE00',
    'https://www.example.com/a': '0312D1010E55026578616D706C652E636F6D2F61FE000000',
    'http://x.y': '0308D101045503782E79FE00',
    'tel:+212600000000': '0312D1010E55052B323132363030303030303030FE000000',
}


class NtagTest(unittest.TestCase):
    def test_encoding_matches_php(self):
        for uri, hexa in VECTORS.items():
            self.assertEqual(ntag.encode_uri(uri).hex().upper(), hexa, uri)
            self.assertEqual(ntag.decode_uri(bytes.fromhex(hexa)), (uri, None))

    def test_long_uri_and_errors(self):
        long = 'https://example.com/' + 'a' * 300
        self.assertEqual(ntag.decode_uri(ntag.encode_uri(long))[0], long)
        self.assertEqual(ntag.decode_uri(b'\xFE\x00\x00\x00'), (None, 'no_ndef'))
        self.assertEqual(ntag.decode_uri(ntag.encode_uri(long)[:10])[1], 'truncated')

    def test_chip_parsing(self):
        self.assertEqual(ntag.parse_cc(bytes.fromhex('E1103E00'))['model'], 'ntag215')
        self.assertFalse(ntag.parse_cc(bytes.fromhex('E110120F'))['writable'])
        self.assertEqual(ntag.model_from_version(bytes.fromhex('0004040201001303')), 'ntag216')
        self.assertTrue(ntag.static_locked(bytes.fromhex('8848F000')))
        self.assertEqual(ntag.normalize_uid('04:a1:b2:c3:d4:e5:f6'), '04A1B2C3D4E5F6')


class SignatureTest(unittest.TestCase):
    def test_signature_matches_php(self):
        # hash_hmac('sha256', NfcProgramming::canonical('POST', 'api/nfc/bridge/report', '1700000000', nonce, '{"a":1}'), 's3cr3t')
        self.assertEqual(sign('s3cr3t', 'POST', 'api/nfc/bridge/report', '1700000000', '00112233445566778899aabbccddeeff', b'{"a":1}'),
                         '6b68f9ea98676390300f47170a2249f7bad628b7c6e4d9cd8efde58aaa566d11')

    def test_http_refused_except_local(self):
        with self.assertRaises(ValueError):
            BridgeClient('http://pos.example.com', 'k', 's')
        BridgeClient('http://127.0.0.1:8099', 'k', 's')


class DemoTaskTest(unittest.TestCase):
    def task(self, url):
        enc = ntag.encode_uri(url)
        return {'task': 'program', 'programming_job_id': 1, 'unit_id': 7, 'unit_no': 1, 'url': url, 'ndef_hex': enc.hex().upper(), 'lock': False}

    def test_program_writes_and_reads_back(self):
        r = DemoReader('ntag213')
        url = 'https://card.hocreative.shop/p/AbCdEfGh23456789'
        rep = run_task(r, self.task(url), 1)
        self.assertNotIn('error', rep)
        self.assertTrue(rep['write_ok'])
        self.assertEqual(rep['cc_hex'], 'E1101200')
        self.assertEqual(ntag.model_from_version(bytes.fromhex(rep['version_hex'])), 'ntag213')
        self.assertEqual(ntag.decode_uri(bytes.fromhex(rep['readback_hex']))[0], url)
        self.assertEqual(rep['lock_hex'][4:], '0000', 'aucun verrou posé')

    def test_corrupted_write_is_reported_raw(self):
        r = DemoReader('ntag213', fail_first_write=True)
        url = 'https://card.hocreative.shop/p/AbCdEfGh23456789'
        rep = run_task(r, self.task(url), 1)
        self.assertNotEqual(ntag.decode_uri(bytes.fromhex(rep['readback_hex']))[0], url, 'le pont renvoie les octets relus, sans les corriger')

    def test_lock_request_refused(self):
        t = self.task('https://x.y/z')
        t['lock'] = True
        self.assertEqual(run_task(DemoReader(), t, 1)['error']['code'], 'lock_refused')

    def test_capacity(self):
        rep = run_task(DemoReader('ntag213'), self.task('https://example.com/' + 'a' * 200), 1)
        self.assertEqual(rep['error']['code'], 'capacity')


if __name__ == '__main__':
    unittest.main()
