"""Couche d'abstraction matérielle : lecteurs PC/SC (ACR122U et compatibles) et lecteur de DÉMONSTRATION.

Le lecteur de démonstration simule une puce NTAG21x en mémoire. Il est signalé partout comme DÉMO,
le serveur l'accepte seulement si le mode démo est activé, et les cartes qu'il « programme » ne
peuvent jamais passer le contrôle qualité ni être livrées.
"""
from __future__ import annotations

import os
import time
from abc import ABC, abstractmethod


class ReaderError(Exception):
    def __init__(self, code: str, message: str):
        super().__init__(message)
        self.code = code


class Reader(ABC):
    name = 'reader'
    is_demo = False

    @abstractmethod
    def wait_for_tag(self, timeout: float) -> str | None:
        """Attend une puce ; renvoie son UID (hexadécimal) ou None à l'échéance."""

    @abstractmethod
    def get_version(self) -> bytes | None:
        """Réponse GET_VERSION (8 octets) ou None si le lecteur ne sait pas l'envoyer."""

    @abstractmethod
    def read4(self, page: int) -> bytes:
        """READ : 16 octets (4 pages) à partir de la page donnée."""

    @abstractmethod
    def write_page(self, page: int, data: bytes) -> None:
        """WRITE : une page de 4 octets."""

    @abstractmethod
    def wait_removal(self, timeout: float) -> bool:
        """Attend que la puce soit retirée."""

    def close(self) -> None:
        pass


class PcscReader(Reader):
    """Lecteur PC/SC via pyscard. Commandes « pseudo-APDU » de type ACR122U :
    FF CA (UID), FF B0 (lecture 16 octets), FF D6 (écriture 4 octets), FF 00 … D4 42 60 (GET_VERSION, InCommunicateThru).
    """

    def __init__(self, index: int = 0, name_filter: str = ''):
        try:
            from smartcard.System import readers  # type: ignore
        except ImportError as e:  # pragma: no cover - dépend du poste
            raise ReaderError('pyscard_missing', 'pyscard non installé : pip install pyscard') from e
        found = [r for r in readers() if name_filter.lower() in str(r).lower()]
        if not found:
            raise ReaderError('no_reader', 'Aucun lecteur PC/SC détecté (pilote, câble USB, service pcscd ?)')
        if index >= len(found):
            raise ReaderError('no_reader', 'Lecteur n° %d absent (%d détecté(s))' % (index, len(found)))
        self._reader = found[index]
        self.name = str(self._reader)
        self._conn = None

    def _connect(self) -> bool:
        from smartcard.Exceptions import CardConnectionException, NoCardException  # type: ignore
        try:
            conn = self._reader.createConnection()
            conn.connect()
            self._conn = conn
            return True
        except (NoCardException, CardConnectionException):
            self._conn = None
            return False

    def _tx(self, apdu: list[int]) -> bytes:
        if self._conn is None:
            raise ReaderError('no_tag', 'Aucune puce sur le lecteur')
        try:
            data, sw1, sw2 = self._conn.transmit(apdu)
        except Exception as e:  # CardConnectionException : puce retirée pendant l'opération
            raise ReaderError('tag_lost', 'Communication interrompue : %s' % e) from e
        if (sw1, sw2) != (0x90, 0x00):
            raise ReaderError('apdu_error', 'Réponse %02X%02X à %s' % (sw1, sw2, bytes(apdu[:5]).hex().upper()))
        return bytes(data)

    def wait_for_tag(self, timeout: float) -> str | None:
        end = time.monotonic() + timeout
        while time.monotonic() < end:
            if self._connect():
                return self._tx([0xFF, 0xCA, 0x00, 0x00, 0x00]).hex().upper()
            time.sleep(0.25)
        return None

    def get_version(self) -> bytes | None:
        try:
            r = self._tx([0xFF, 0x00, 0x00, 0x00, 0x03, 0xD4, 0x42, 0x60])
        except ReaderError:
            return None
        # Réponse PN533 : D5 43 <statut> <8 octets>
        if len(r) >= 11 and r[0] == 0xD5 and r[1] == 0x43 and r[2] == 0x00:
            return r[3:11]
        return None

    def read4(self, page: int) -> bytes:
        r = self._tx([0xFF, 0xB0, 0x00, page & 0xFF, 0x10])
        if len(r) != 16:
            raise ReaderError('read_failed', 'Lecture page %d : %d octets' % (page, len(r)))
        return r

    def write_page(self, page: int, data: bytes) -> None:
        if len(data) != 4:
            raise ValueError('4 octets attendus')
        if page < 4:
            raise ReaderError('protected_page', 'Écriture refusée en page %d (UID / verrous / CC)' % page)
        self._tx([0xFF, 0xD6, 0x00, page & 0xFF, 0x04] + list(data))

    def wait_removal(self, timeout: float) -> bool:
        end = time.monotonic() + timeout
        while time.monotonic() < end:
            try:
                self._tx([0xFF, 0xCA, 0x00, 0x00, 0x00])
            except ReaderError:
                if not self._connect():
                    return True
            time.sleep(0.3)
        return False

    def close(self) -> None:
        if self._conn is not None:
            try:
                self._conn.disconnect()
            except Exception:
                pass


class DemoReader(Reader):
    """DÉMONSTRATION — puce NTAG21x simulée en mémoire. Jamais pour la production."""

    is_demo = True
    VERSION = {'ntag213': 0x0F, 'ntag215': 0x11, 'ntag216': 0x13}
    CC = {'ntag213': 0x12, 'ntag215': 0x3E, 'ntag216': 0x6D}
    PAGES = {'ntag213': 45, 'ntag215': 135, 'ntag216': 231}

    def __init__(self, model: str = 'ntag213', fail_first_write: bool = False):
        if model not in self.VERSION:
            raise ReaderError('bad_model', 'Modèle démo inconnu : ' + model)
        self.model = model
        self.name = 'DÉMO — puce %s simulée (aucun matériel)' % model.upper()
        self._fail = fail_first_write
        self._mem: list[bytearray] = []
        self.uid = ''

    def wait_for_tag(self, timeout: float) -> str | None:
        uid = bytes([0x04]) + os.urandom(6)
        self.uid = uid.hex().upper()
        self._mem = [bytearray(4) for _ in range(self.PAGES[self.model])]
        self._mem[0][:] = uid[:3] + bytes([0x88 ^ uid[0] ^ uid[1] ^ uid[2]])
        self._mem[1][:] = uid[3:7]
        self._mem[2][:] = bytes([uid[3] ^ uid[4] ^ uid[5] ^ uid[6], 0x48, 0x00, 0x00])
        self._mem[3][:] = bytes([0xE1, 0x10, self.CC[self.model], 0x00])
        return self.uid

    def get_version(self) -> bytes | None:
        return bytes([0x00, 0x04, 0x04, 0x02, 0x01, 0x00, self.VERSION[self.model], 0x03])

    def read4(self, page: int) -> bytes:
        n = len(self._mem)
        return b''.join(bytes(self._mem[(page + i) % n]) for i in range(4))

    def write_page(self, page: int, data: bytes) -> None:
        if page < 4 or page >= len(self._mem) - 5:
            raise ReaderError('protected_page', 'Page %d non inscriptible' % page)
        if self._fail:
            self._fail = False
            data = bytes(b ^ 0xFF for b in data)  # écriture corrompue (test de la relecture)
        self._mem[page][:] = data

    def wait_removal(self, timeout: float) -> bool:
        return True
