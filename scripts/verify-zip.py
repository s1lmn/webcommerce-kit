"""Verify content equality, including the committed ZIP on machines with different zlib builds."""
from zipfile import ZipFile
from pathlib import Path
from hashlib import sha256

base = Path(__file__).resolve().parents[1]
plugin = base / 'webcommerce-kit'
archive = base / 'dist/webcommerce-kit.zip'
expected = {p.relative_to(base).as_posix():p for p in plugin.rglob('*') if p.is_file()}
expected['webcommerce-kit/LICENSE'] = base / 'LICENSE'
with ZipFile(archive) as package:
    assert set(package.namelist()) == set(expected)
    assert len(package.namelist()) == len(expected)
    assert package.testzip() is None
    for name, source in expected.items():
        assert name.endswith(('.php','.css','.js','/LICENSE')), name
        assert not source.is_symlink()
        assert package.read(name) == source.read_bytes(), name
digest = sha256(archive.read_bytes()).hexdigest()
assert digest == archive.with_suffix('.zip.sha256').read_text().split()[0]
print('Verified:', len(expected), 'ZIP entries match the source byte-for-byte')
