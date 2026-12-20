import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { createServer } from 'vite';

const original = process.cwd();
const root = fs.mkdtempSync(path.join(os.tmpdir(), 'wallet-vite-'));
const marker = 'PRIVATE_TEST_MARKER';
const privateFiles = ['.env', 'app/Test.php', 'storage/logs/laravel.log', 'public/index.php', 'resources/views/test.blade.php', 'config/private.txt'];
let server;
try {
    for (const name of ['vite.config.js', 'package.json']) fs.copyFileSync(name, path.join(root, name));
    fs.symlinkSync(path.join(original, 'node_modules'), path.join(root, 'node_modules'), process.platform === 'win32' ? 'junction' : 'dir');
    process.chdir(root);
    for (const file of privateFiles) {
        fs.mkdirSync(path.dirname(file), { recursive: true });
        fs.writeFileSync(file, marker);
    }
    for (const type of ['css', 'js']) {
        fs.mkdirSync('resources/' + type);
        fs.writeFileSync('resources/' + type + '/app.' + type, '/* public */');
    }
    server = await createServer({ root, server: { host: '127.0.0.1' }, logLevel: 'silent' });
    await server.listen();
    const origin = 'http://127.0.0.1:' + server.httpServer.address().port;
    for (const file of privateFiles) {
        for (const url of ['/' + file, '/@fs/' + root + '/' + file + '?raw']) {
            const response = await fetch(origin + url);
            assert.ok([403, 404].includes(response.status), file + ' returned ' + response.status);
            assert.ok(!(await response.text()).includes(marker));
        }
    }
    for (const url of ['/@vite/client', '/resources/css/app.css', '/resources/js/app.js']) {
        assert.equal((await fetch(origin + url)).status, 200, url);
    }
    console.log('Vite protege los archivos privados y sirve los recursos públicos.');
} finally {
    await server?.close();
    process.chdir(original);
    fs.rmSync(root, { recursive: true, force: true });
}
