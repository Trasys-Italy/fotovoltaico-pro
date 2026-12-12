import hashlib, json, pathlib, re, sys, zipfile
archive, target, *candidate = sys.argv[1:]
assert len(candidate) <= 1
commit = candidate[0] if candidate else 'a316501ae880dd11d783d3815b34f39c87c7737a'
assert re.fullmatch(r'[0-9a-f]{40}', commit)
root = pathlib.Path(target)
with zipfile.ZipFile(archive) as z:
    names = [x.filename for x in z.infolist() if not x.is_dir()]
    assert len(names) == len(set(names))
    for n in names:
        assert re.fullmatch(r'[A-Za-z0-9._/-]+', n)
        assert not n.startswith('/') and all(p not in ('', '.', '..') for p in n.split('/'))
        assert n.startswith('public/') or n in ('manifest.json','content-seed.json')
    m = json.loads(z.read('manifest.json'))
    assert m['kind'] == 'staging-overlay-only'
    assert m['commit'] == commit
    assert set(names) == {'manifest.json'} | {x['path'] for x in m['files']}
    for x in m['files']:
        data = z.read(x['path'])
        assert len(data) == x['bytes'] and hashlib.sha256(data).hexdigest() == x['sha256']
        if x['path'].startswith('public/'):
            assert not re.search(r'(?:^|/)(?:config\.php|\.env|app\.key|activation\.token|fcc-access\.hash|[^/]+\.(?:sql|sqlite|pem|key|bak))$', x['path'], re.I)
    assert 'public/fcc/index.html' not in names
    assert 'public/backend/index.php' not in names
    assert 'public/fcc/.htaccess' in names
    assert 'public/backend/content/.htaccess' in names
    if candidate:
        assert 'public/backend/image-variants.php' in names
        assert 'public/backend/plugin-runtime.php' in names
        for plugin in ('tps-image-optimizer', 'tps-newsletter-social', 'tps-seo-manager'):
            base = f'public/backend/plugins/{plugin}/'
            assert 'Require all denied' in z.read(base + '.htaccess').decode()
            manifest = base + '.twc-files.json'
            files = json.loads(z.read(manifest))['files']
            assert 'twc-plugin.json' in files
            assert set(files) == {n[len(base):] for n in names if n.startswith(base) and n != manifest}
            for path, digest in files.items():
                assert hashlib.sha256(z.read(base + path)).hexdigest() == digest
    z.extractall(root)
print('Overlay checksum and manifest verified')
