#!/usr/bin/env python3
"""Offline release workflow regression using fake secrets in a temporary tree.
Uses the real zip binary when installed; otherwise a zipfile shim preserves
-y semantics. Validation, rsync filtering, staging and checksums always execute
the actual workflow shell code. Requires PyYAML, bash and rsync.
"""
from pathlib import Path
import hashlib, os, shutil, subprocess, tempfile, yaml, zipfile
workflow = Path(__file__).resolve().parents[2] / '.github/workflows/release.yml'
native_zip = shutil.which('zip')
data = yaml.safe_load(workflow.read_text())
steps = {s['name']: s for s in data['jobs']['build-release']['steps']}
checks = 0
def check(ok, what):
    global checks
    if not ok: raise AssertionError(what)
    checks += 1
for step in steps.values():
    if 'run' in step:
        r = subprocess.run(['bash', '-n'], input=step['run'], text=True, capture_output=True)
        check(r.returncode == 0, step['name'] + ': shell syntax')
        check('${{ github.ref_name }}' not in step['run'], step['name'] + ': no tag interpolation in shell code')
with tempfile.TemporaryDirectory(prefix='musedock-release-security-') as tmp:
    base = Path(tmp); source = base/'checkout with spaces'; source.mkdir()
    runner = base/'runner with spaces'; runner.mkdir()
    binary = base/'bin'; binary.mkdir()
    if native_zip is None:
        shim = binary/'zip'
        shim.write_text('''#!/usr/bin/env python3
import os, stat, sys, zipfile
assert sys.argv[1:3] == ['-r', '-y']
archive, root = sys.argv[3:]
with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED) as z:
    for parent, dirs, files in os.walk(root, followlinks=False):
        z.write(parent, parent + '/')
        for name in files + [d for d in dirs if os.path.islink(os.path.join(parent, d))]:
            p = os.path.join(parent, name)
            if os.path.islink(p):
                item = zipfile.ZipInfo(p)
                item.create_system = 3
                item.external_attr = (stat.S_IFLNK | 0o777) << 16
                z.writestr(item, os.readlink(p))
            else:
                z.write(p, p)
''')
        shim.chmod(0o700)
    good = ['core/app.php', 'vendor/autoload.php', 'public/index.php', 'public/assets/css/main.css', 'modules/example/routes.php', 'database/migrations/schema.php']
    bad = ['.env', '.env.bak-20261130', '.env.production', 'core/.env.secret', 'config/service.env', 'backups/database.sql', 'storage/logs/production.log', 'storage/tenants/5/secret.sqlite', 'storage/app/media/tenant_1/file.png', 'uploads/site/file.jpg', 'public/media/private.png', 'public/storage/avatars/name.png', 'public/uploads/file.jpg', 'public/assets/uploads/name.png', 'assets/uploads/file.png', 'private-plugins-staging/secret.php', 'config/config.local.php', 'install.lock', 'private.pem', 'private.key', '.aws/credentials', '.ssh/id_rsa', '.git/config', '.github/workflows/release.yml']
    for relative in good + bad:
        p = source/relative; p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text('SAFE_CODE' if relative in good else 'REAL_SECRET_MUST_NOT_SHIP')
    template = source/'.env.example'; template.write_text('APP_KEY=example-only\n')
    (source/'storage/.htaccess').write_text('Require all denied\n')
    outside = base/'outside-secret'; outside.write_text('OUTSIDE_SECRET_MUST_NOT_SHIP')
    (source/'unsafe_link').symlink_to(outside)
    (source/'internal_env_link').symlink_to('.env')
    output = base/'outputs'; output.touch()
    env = os.environ | {'GITHUB_WORKSPACE': str(source), 'RUNNER_TEMP': str(runner), 'GITHUB_OUTPUT': str(output), 'PATH': str(binary) + ':' + os.environ['PATH'], 'RELEASE_VERSION': 'v1.2.3'}
    def run(name):
        return subprocess.run(['bash', '-e'], input=steps[name]['run'], cwd=source, env=env, text=True, capture_output=True)
    for version in ['v1.2.3', 'v0.0.0', 'v1.2.3-rc.1+build.42']:
        env['RELEASE_VERSION'] = version
        check(run('Validate release inputs').returncode == 0, 'safe SemVer accepted: ' + version)
    for version in ['v1.2.3;touch marker', 'v1.2.3$(touch marker)', 'v1.2.3`touch marker`', 'v1.2.3/../../escape', 'v1.2.3\nextra', 'v01.2.3', 'v1.2.3-01', 'v1.2.3-rc..1']:
        env['RELEASE_VERSION'] = version
        check(run('Validate release inputs').returncode != 0, 'unsafe/invalid version rejected: ' + repr(version))
    check(not (source/'marker').exists(), 'version payload was never executed')
    env['RELEASE_VERSION'] = 'v1.2.3'
    template.unlink()
    check(run('Validate release inputs').returncode != 0 and not template.exists(), 'missing template rejected without copying real .env')
    template.symlink_to('.env')
    check(run('Validate release inputs').returncode != 0, 'template symlink to real secrets rejected')
    template.unlink(); template.write_text('APP_KEY=example-only\n')
    result = run('Create release archive')
    check(result.returncode == 0, 'actual staging/filter/archive shell succeeds: ' + result.stderr)
    check(source.is_dir() and (source/'.env').read_text() == 'REAL_SECRET_MUST_NOT_SHIP', 'original checkout stays intact')
    archive = runner/'musedock-v1.2.3-complete.zip'
    with zipfile.ZipFile(archive) as z:
        names = set(z.namelist()); prefix = 'musedock-v1.2.3/'
        for relative in good:
            check(prefix + relative in names, 'application source kept: ' + relative)
        for relative in bad:
            check(prefix + relative not in names, 'sensitive/runtime file omitted: ' + relative)
        check(z.read(prefix + '.env.example') == b'APP_KEY=example-only\n', 'only the reviewed template is included')
        check(prefix + 'storage/logs/' in names and prefix + 'storage/app/media/' in names, 'clean runtime directory skeleton included')
        check(z.read(prefix + 'storage/.htaccess') == b'Require all denied\n', 'storage protection retained')
        check(prefix + 'unsafe_link' not in names, 'out-of-tree symlink omitted')
        check(z.read(prefix + 'internal_env_link') == b'.env', 'in-tree symlink stored without following it')
        for name in names:
            if not name.endswith('/'):
                content = z.read(name)
                check(b'REAL_SECRET_MUST_NOT_SHIP' not in content and b'OUTSIDE_SECRET_MUST_NOT_SHIP' not in content, 'archive has no fake secret bytes')
    result = run('Calculate checksums')
    check(result.returncode == 0, 'unchanged checksum shell succeeds: ' + result.stderr)
    digest = (runner/'musedock-v1.2.3-checksums.txt').read_text()
    check(hashlib.sha256(archive.read_bytes()).hexdigest() in digest, 'SHA256 matches generated ZIP')
    check(hashlib.md5(archive.read_bytes()).hexdigest() in digest, 'legacy MD5 matches generated ZIP')
print(f'PASS: {checks} release workflow security checks; isolated fake secrets only, no network or publication.')
if native_zip is None:
    print('NOTE: zip is unavailable; only archive creation used the local zipfile shim with -y semantics.')
else:
    print(f'Archive creation used the real zip binary: {native_zip}')
