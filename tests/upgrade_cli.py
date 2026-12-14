"""Exercise the actual CLI against a disposable site. Run as a non-root user."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

source = Path(__file__).resolve().parents[1]
model = r"""<?php
namespace think { class App { function initialize() {} } }
namespace app\admin\model {
    class PluginModel {
        private $key;
        function where($key) { $this->key = $key; return $this; }
        function field($fields) { return $this; }
        function find() {
            if ($this->key['name'] === 'IdcsmartClientLevel') throw new \RuntimeException('Retired plugin queried');
            if ($this->key['name'] !== 'GeetestCaptcha') return null;
            return ['id'=>17, 'status'=>0, 'config'=>file_get_contents('settings'),
                'version'=>trim(file_get_contents('version'))];
        }
        function localUpgrade($key) {
            file_put_contents('calls', 'x', FILE_APPEND);
            if (file_get_contents('settings') === '{' || is_file('reject')) return ['status'=>400];
            file_put_contents('version', '1.3.13');
            file_put_contents('public/plugins/captcha/GeetestCaptcha_version.txt', '1.3.13');
            return ['status'=>200];
        }
    }
}
"""

def run(action, status, expected):
    result = subprocess.run(['php', str(task/'upgrade.php'), action, str(site)],
                            text=True, stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
    if result.returncode != status or expected not in result.stdout:
        raise RuntimeError(f'{action}: {result.returncode} {result.stdout}')
    return result.stdout

if os.geteuid() == 0:
    raise SystemExit('Run as a non-root site user for permission checks')
with tempfile.TemporaryDirectory() as tmp:
    task = Path(tmp)/'task'
    site = Path(tmp)/'site'
    base = site/'public/plugins'
    folder = base/'captcha/geetest_captcha'
    marker = folder.parent/'GeetestCaptcha_version.txt'
    for path in (task, folder, site/'runtime', site/'vendor'):
        path.mkdir(parents=True)
    for f in ('upgrade.php','catalog.json'):
        shutil.copyfile(source/f, task/f)
    (site/'config.php').write_text('<?php')
    (site/'vendor/autoload.php').write_text(model)
    entry = folder/'GeetestCaptcha.php'
    entry.write_text("<?php return ['version'=>'1.3.13'];")
    (folder/'v10-manifest.json').write_text(json.dumps({'version':'1.3.13', 'files':{
        str(entry.relative_to(base)):hashlib.sha256(entry.read_bytes()).hexdigest()}}))
    (site/'version').write_text('1.3.12')
    (site/'settings').write_text('{}')
    marker.write_text('1.3.12')
    (task/'state').mkdir()
    catalog = task/'catalog.json'
    original_catalog = catalog.read_bytes()
    # An old task may have left a pending receipt for an unrelated provider.
    previous = task/'state'/(hashlib.sha256(str(site).encode()).hexdigest()+'-IdcsmartClientLevel-17.json')
    previous.write_text('{"pending":"2.0.8"}')
    for invalid in (b'{', b'{}'):
        catalog.write_bytes(invalid)
        run('--check', 1, 'catalog')
    catalog.write_bytes(original_catalog)
    for path in [marker, task/'state', site/'runtime', folder.parent]:
        original = path.stat().st_mode
        try:
            path.chmod(original & ~0o222)
            for action in ('--check','--run'):
                run(action, 1, 'permissions')
        finally:
            path.chmod(original)
    (site/'settings').write_text('{')
    for action in ('--check','--run'):
        run(action, 1, 'config')
    assert not (site/'calls').exists() and list((task/'state').iterdir()) == [previous]
    (site/'settings').write_text('{}')
    run('--check', 0, 'READY')
    run('--run', 0, 'UPDATED')
    assert (site/'version').read_text() == marker.read_text() == '1.3.13'
    assert run('--run', 0, '') == '' and (site/'calls').read_text() == 'x'
    (site/'version').write_text('1.3.12')
    (site/'reject').touch()
    run('--run', 1, 'rejected')
    (site/'reject').unlink()
    run('--run', 1, 'review')
    assert (site/'calls').read_text() == 'xx'
    assert previous.read_text() == '{"pending":"2.0.8"}'
    print('PASS permissions, config recovery, repeat, pending migration')


# The index for each later patch lives in the package, not the fallback catalog.
with tempfile.TemporaryDirectory() as tmp:
    base = Path(tmp)
    (base/'.offline-test-fixture').touch()
    for name, spec in json.loads((source/'catalog.json').read_text()).items():
        folder = base/spec['module']/spec['folder']
        folder.mkdir(parents=True)
        series, patch = spec['version'].rsplit('.', 1)
        version = f'{series}.{int(patch)+1}'
        entry = folder/(name+'.php')
        entry.write_text(f"<?php return ['version'=>'{version}'];")
        (folder/'extra.txt').write_text('bundle')
        files = {str(f.relative_to(base)):hashlib.sha256(f.read_bytes()).hexdigest()
                 for f in folder.iterdir()}
        (folder/'v10-manifest.json').write_text(json.dumps({'version':version, 'files':files}))
    subprocess.run(['php', str(source/'test.php'), tmp], check=True)
