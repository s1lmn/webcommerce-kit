"""Build a deterministic admin-installable ZIP from an explicit allowlist."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
import hashlib
import re

root = Path(__file__).resolve().parents[1]
folder = root / 'webcommerce-kit'
paths = [folder / 'webcommerce-kit.php', *folder.glob('includes/*.php'), *folder.glob('assets/*.css'), *folder.glob('assets/*.js')]
target = root / 'dist/webcommerce-kit.zip'
target.parent.mkdir(exist_ok=True)
for path in paths:
    assert not path.is_symlink() and path.resolve().is_relative_to(folder)
    text = path.read_text()
    assert not re.search(r'BEGIN [A-Z ]*PRIVATE KEY|(?:gh[pousr]_|github_pat_|sk-live-|sk_live_|AKIA)[A-Za-z0-9_]{12,}', text), path
with ZipFile(target, 'w') as out:
    for path in sorted(paths) + [root / 'LICENSE']:
        entry = ZipInfo('webcommerce-kit/LICENSE' if path.name == 'LICENSE' else str(path.relative_to(root)))
        entry.external_attr = 0o100644 << 16
        out.writestr(entry, path.read_bytes(), compress_type=ZIP_DEFLATED, compresslevel=9)
with ZipFile(target) as archive:
    assert archive.testzip() is None
    assert len(archive.filelist) == len(paths) + 1
digest = hashlib.sha256(target.read_bytes()).hexdigest()
target.with_suffix('.zip.sha256').write_text(f'{digest}  dist/{target.name}\n')
print(f'{len(paths)+1} files • {target.stat().st_size} bytes • sha256 {digest}')
