#!/usr/bin/env python3
"""Regression tests for the fail-closed installer release checksum gate."""
import importlib.util
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest

SCRIPT = Path(__file__).resolve().parents[1] / "scripts/verify-joomla56-tested-packages.py"
SPEC = importlib.util.spec_from_file_location("gate", SCRIPT)
GATE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(GATE)


class ReleaseChecksumTest(unittest.TestCase):
    def setUp(self):
        temporary = TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        root = Path(temporary.name)
        self.dist = root / "dist"
        self.reports = root / "reports"
        self.dist.mkdir()
        self.reports.mkdir()
        for asset in GATE.ASSETS:
            (self.dist / asset).write_bytes(asset.encode())
        self.lines = [
            f"{GATE.checksum(self.dist / asset)}  {asset}\n"
            for asset in GATE.ASSETS
        ]
        for name in GATE.REPORTS:
            path = self.reports / name
            path.mkdir()
            (path / GATE.REPORT_FILE).write_text("".join(self.lines))
        self.report = self.reports / GATE.REPORTS[-1] / GATE.REPORT_FILE

    def reject(self):
        with self.assertRaises((ValueError, FileNotFoundError)):
            GATE.verify(self.dist, self.reports)
        self.assertFalse((self.dist / GATE.REPORT_FILE).exists())

    def test_exact_matrix(self):
        GATE.verify(self.dist, self.reports)
        self.assertEqual((self.dist / GATE.REPORT_FILE).read_text(), "".join(self.lines))

    def test_missing_archive_in_report(self):
        self.report.write_text("".join(self.lines[:-1]))
        self.reject()

    def test_duplicate_archive(self):
        self.report.write_text("".join(self.lines + self.lines[:1]))
        self.reject()

    def test_unexpected_archive(self):
        self.report.write_text("".join(self.lines) + "0" * 64 + "  other.zip\n")
        self.reject()

    def test_wrong_digest(self):
        self.report.write_text("0" * 64 + self.lines[0][64:] + "".join(self.lines[1:]))
        self.reject()

    def test_modified_release_zip(self):
        (self.dist / GATE.ASSETS[2]).write_bytes(b"changed")
        self.reject()

    def test_missing_report(self):
        self.report.unlink()
        self.reject()

    def test_missing_matrix_job(self):
        self.report.unlink()
        self.report.parent.rmdir()
        self.reject()

    def test_extra_matrix_job(self):
        (self.reports / "tested-packages-unexpected").mkdir()
        self.reject()

    def test_path_traversal(self):
        self.report.write_text("0" * 64 + "  ../outside.zip\n" + "".join(self.lines))
        self.reject()


if __name__ == "__main__":
    unittest.main()
