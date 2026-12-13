"""Build the self-contained site task. Run from the repository root."""
from pathlib import Path
import hashlib
import re
import sys
import zipfile

guide = Path('README.md').read_bytes()
tag = re.search(rb'/releases/download/(v\d+\.\d+\.\d+)/', guide).group(1).decode()
name = f'v10-offline-upgrade-{tag[1:]}.zip'
if (len(sys.argv) > 1 and sys.argv[1] != tag) or name.encode() not in guide:
    raise SystemExit('Release version does not match the installation guide')

dist = Path('dist')
dist.mkdir(exist_ok=True)
package = dist/name
with zipfile.ZipFile(package, 'w') as archive:
    for filename in ('README.md', 'LICENSE', 'catalog.json', 'upgrade.php', 'state/'):
        info = zipfile.ZipInfo('v10-upgrade/' + filename, (2026, 12, 13, 16, 32, 0))
        info.external_attr = (0o40700 << 16 | 16) if info.is_dir() else 0o100600 << 16
        data = b'' if info.is_dir() else Path(filename).read_bytes()
        archive.writestr(info, data, zipfile.ZIP_DEFLATED)
(dist/'INSTALLATION.md').write_bytes(guide)
(dist/'SHA256SUMS.txt').write_text(hashlib.sha256(package.read_bytes()).hexdigest() + '  ' + name + '\n')
