import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { cp, mkdir, mkdtemp, readFile, realpath, rm, writeFile } from 'node:fs/promises';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const php = process.env.PHP_BIN || 'php';
const chrome = process.env.CHROME_BIN;
assert(chrome, 'Define CHROME_BIN con la ruta del ejecutable de Chrome o Chromium.');
const tempBase = await realpath(process.env.SISTEMA2_WEB_TMP || tmpdir());
const temp = await mkdtemp(path.join(tempBase, 'sistema2-web-'));
const project = path.join(temp, 'proyecto');
const profile = path.join(temp, 'chrome');
const programs = [];
let browser;

function run(file, { args = [], input } = {}) {
    const result = spawnSync(php, [file, ...args], { cwd: project, encoding: 'utf8', input, windowsHide: true });
    if (result.error) throw result.error;
    assert.equal(result.status, 0, result.stderr || 'Falló ' + file);
    return result.stdout;
}

function background(exe, args) {
    const child = spawn(exe, args, { cwd: project, stdio: 'ignore', windowsHide: true });
    const entry = { child, done: new Promise(resolve => { child.once('close', resolve); child.once('error', resolve); }) };
    programs.push(entry);
    return child;
}

async function waitFor(check, label) {
    for (let tries = 0; tries < 80; tries++) {
        const result = await check().catch(() => null);
        if (result) return result;
        await new Promise(resolve => setTimeout(resolve, 200));
    }
    throw new Error('Tiempo agotado: ' + label);
}

async function puerto() {
    const listener = createServer();
    await new Promise((resolve, reject) => {
        listener.once('error', reject);
        listener.listen(0, '127.0.0.1', resolve);
    });
    const port = listener.address().port;
    await new Promise(resolve => listener.close(resolve));
    return port;
}

async function conectar(url) {
    const socket = new WebSocket(url);
    await new Promise((resolve, reject) => {
        socket.addEventListener('open', resolve, { once: true });
        socket.addEventListener('error', reject, { once: true });
    });
    let next = 0;
    const pending = new Map();
    const errors = [];
    socket.addEventListener('message', ({ data }) => {
        const reply = JSON.parse(data);
        if (reply.method === 'Runtime.exceptionThrown') {
            errors.push(reply.params.exceptionDetails.exception?.description || reply.params.exceptionDetails.text);
        }
        const handlers = pending.get(reply.id);
        if (!handlers) return;
        pending.delete(reply.id);
        if (reply.error) handlers.reject(new Error(reply.error.message));
        else handlers.resolve(reply.result);
    });
    socket.addEventListener('close', () => {
        for (const { reject } of pending.values()) reject(new Error('Chrome cerró la conexión.'));
    });
    const send = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++next;
        pending.set(id, { resolve, reject });
        socket.send(JSON.stringify({ id, method, params }));
    });
    return { send, errors, close: () => socket.close() };
}

try {
    await mkdir(path.join(project, 'config'), { recursive: true });
    for (const directory of ['app', 'database', 'herramientas', 'public', 'tests', 'vendor']) {
        await cp(path.join(root, directory), path.join(project, directory), { recursive: true });
    }
    await cp(path.join(root, 'config/modulos.php'), path.join(project, 'config/modulos.php'));
    await cp(path.join(root, 'config/config.registros.php'), path.join(project, 'config/config.registros.php'));
    await writeFile(path.join(project, '.instalacion-pruebas-web'), '');
    const admin = 'navegador@tpbs.test';
    const access = run('database/inicializar_registros.php', { input: `Administración de prueba\n${admin}\n` });
    const password = access.match(/Contrase.a: ([a-f0-9]{24})\s/)?.[1];
    assert(password, 'El inicializador no generó la credencial administrativa.');
    const data = JSON.parse(run('tests/Navegador/fixture.php'));

    const address = '127.0.0.1:' + await puerto();
    const base = 'http://' + address;
    background(php, ['-S', address, '-t', 'public']);
    background(chrome, [
        '--headless=new', '--disable-background-networking', '--no-first-run', '--no-default-browser-check',
        '--enable-unsafe-swiftshader', '--use-angle=swiftshader', '--remote-debugging-port=0',
        '--user-data-dir=' + profile, 'about:blank',
    ]);
    await waitFor(async () => (await fetch(base + '/login')).ok, 'servidor PHP');
    const port = await waitFor(async () => (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split(/\r?\n/)[0], 'inicio de Chrome');
    const tab = await waitFor(async () => (await (await fetch('http://127.0.0.1:' + port + '/json/list')).json()).find(t => t.type === 'page'), 'pestaña');
    browser = await conectar(tab.webSocketDebuggerUrl);
    const { send } = browser;
    await send('Runtime.enable');

    async function evaluate(fn, ...args) {
        const response = await send('Runtime.evaluate', {
            expression: '(' + fn.toString() + ')(...' + JSON.stringify(args) + ')', awaitPromise: true, returnByValue: true,
        });
        if (response.exceptionDetails) throw new Error(response.exceptionDetails.exception?.description || response.exceptionDetails.text);
        return response.result.value;
    }

    async function go(route) {
        await send('Page.navigate', { url: base + route });
        await waitFor(() => evaluate(r => location.pathname === r && document.readyState === 'complete', route), 'carga de ' + route);
    }

    async function submit(action, fields, expected) {
        const result = await evaluate(async (route, values) => {
            const form = [...document.forms].find(f => f.getAttribute('action') === route);
            if (!form) throw new Error('No se encontró el formulario ' + route);
            const body = new FormData(form);
            for (const [name, value] of Object.entries(values)) {
                if (!form.elements.namedItem(name)) throw new Error('Falta el control ' + name + ' en ' + route);
                body.set(name, value);
            }
            const reply = await fetch(form.action, { method: 'POST', body });
            const html = new DOMParser().parseFromString(await reply.text(), 'text/html');
            return {
                status: reply.status, route: new URL(reply.url).pathname, redirected: reply.redirected,
                error: html.querySelector('[role=alert]')?.textContent.trim(),
            };
        }, action, fields);
        assert(result.status === 200 && result.redirected && expected.test(result.route), JSON.stringify(result));
        await go(result.route);
        return result.route;
    }

    const mobile = { width: 390, height: 844, deviceScaleFactor: 1, mobile: true };
    await send('Emulation.setDeviceMetricsOverride', mobile);
    await go('/login');
    await submit('/login', { email: admin, clave: password }, /^\/$/);
    assert(await evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 900, deviceScaleFactor: 1, mobile: false });

    const container = String(data.contenedor.id);
    const gate = { contenedor_id: container, placa: 'QA-001', carril: '1', chofer: 'Conductor de prueba' };
    await go('/m05/nuevo');
    const entrada = await submit('/m05/guardar', { ...gate, tipo: 'entrada' }, /^\/m05\/\d+$/);
    const entradaId = entrada.split('/').at(-1);
    run('tests/Navegador/fixture.php', { args: ['entrada-antigua', entradaId] });
    const position = '/m02/posicion/' + data.posicion.id;
    await go(position);
    await submit(position + '/asignar', { contenedor_id: container }, /^\/m02\/posicion\/\d+$/);
    assert.match(await evaluate(() => document.querySelector('main').innerText), new RegExp(data.contenedor.numero));

    await go('/m02/3d');
    await evaluate(() => {
        const filtro = document.querySelector('#patio-bloque');
        filtro.value = 'H';
        filtro.dispatchEvent(new Event('change'));
    });
    await waitFor(() => evaluate(() => !!document.querySelector('#patio-3d canvas')
        && document.querySelector('#patio-estado')?.innerText.includes('1 contenedores visibles')), 'dibujo del patio 3D');
    const ficha = await evaluate(async id => (await fetch('/api/3d/patio/contenedor/' + id)).json(), container);
    assert.equal(ficha.numero, data.contenedor.numero);
    assert.equal(ficha.posicion.codigo, data.posicion.codigo);
    assert(ficha.historial.some(row => row.evento === 'patio_asignado'));

    await go('/m12/nuevo');
    await submit('/m12/guardar', {
        contenedor_id: container, momento: 'salida', descripcion: 'Inspección sin daños de la prueba web',
        estado: 'Cerrado', sin_danos: '1',
    }, /^\/m12\/\d+$/);
    await go('/m19/nuevo');
    await submit('/m19/guardar', { contenedor_id: container, numero_precinto: 'QA-PRECINTO-01' }, /^\/m19\/\d+$/);
    await go(position);
    await submit(position + '/liberar', {}, /^\/m02\/posicion\/\d+$/);
    await go('/m05/nuevo');
    await submit('/m05/guardar', { ...gate, tipo: 'salida' }, /^\/m05\/\d+$/);

    await go('/m10');
    const cargo = await submit('/m10', { gate_entrada_id: entradaId }, /^\/m10\/\d+$/);
    await go('/m09');
    const factura = await submit('/m09', { visita_id: String(data.visita) }, /^\/m09\/\d+$/);
    await submit(factura + '/cargos', { 'almacenamiento[]': cargo.split('/').at(-1) }, /^\/m09\/\d+$/);
    await submit(factura + '/emitir', {}, /^\/m09\/\d+$/);
    const facturaTexto = await evaluate(() => document.querySelector('main').innerText);
    assert.match(facturaTexto, /Emitida/);
    assert.match(facturaTexto, /Almacenamiento · DEM-/);

    await go('/m17');
    const reporte = await submit('/m17/generar', { tipo: '8', visita_id: String(data.visita) }, /^\/m17\/\d+$/);
    await go('/m17');
    const autenticidad = await evaluate(async route => {
        const download = await fetch(route + '/archivo');
        const pdf = await download.blob();
        const form = document.querySelector('form[action="/m17/verificar"]');
        const body = new FormData(form);
        body.set('pdf', pdf, 'comprobacion.pdf');
        const response = await fetch(form.action, { method: 'POST', body });
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        return { encabezado: await pdf.slice(0, 5).text(), estado: html.querySelector('[role=status]')?.textContent };
    }, reporte);
    assert.equal(autenticidad.encabezado, '%PDF-');
    assert.match(autenticidad.estado, /Auténtico/);
    const lote = JSON.parse(run('tests/Navegador/fixture.php', { args: ['entrada-lote'] }));
    await go('/m02');
    const asignacion = await evaluate(async ids => {
        const form = document.querySelector('form[action="/m02/asignar-varios"]');
        if (!form) throw new Error('Falta el formulario de asignación múltiple.');
        form.elements.namedItem('bloque_destino').value = 'H';
        for (const option of form.querySelectorAll('select[name="contenedores[]"] option')) {
            option.selected = ids.includes(Number(option.value));
        }
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form) });
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        return { status: response.status, url: response.url, aviso: html.querySelector('[role="status"]')?.textContent };
    }, lote);
    assert.equal(asignacion.status, 200);
    assert.match(asignacion.aviso, /2 contenedores asignados correctamente/);
    assert.match(asignacion.url, /bloque=H/);
    const ubicaciones = await evaluate(async () => (await fetch('/api/3d/patio')).json());
    assert.equal(ubicaciones.filter(row => lote.includes(row.contenedor_id) && row.bloque === 'H').length, 2);
    await send('Emulation.setDeviceMetricsOverride', mobile);
    await go('/m02');
    assert(await evaluate(() => document.documentElement.scrollWidth <= innerWidth));

    const estiba = JSON.parse(run('tests/Navegador/fixture.php', { args: ['estiba-lote'] }));
    await go('/m01/' + estiba.plan);
    assert(await evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await evaluate(() => document.querySelector('#asignacion-multiple').scrollIntoView({ block: 'start' }));
    let captura = await send('Page.captureScreenshot', { format: 'png' });
    await writeFile(path.join(tempBase, 'PTMR-estiba-lotes-movil.png'), Buffer.from(captura.data, 'base64'));
    const carga = await evaluate(async ({ plan, contenedores }) => {
        const form = document.querySelector('form[action="/m01/' + plan + '/asignar-varios"]');
        if (!form) throw new Error('Falta la asignación múltiple de estiba.');
        for (const option of form.querySelectorAll('select[name="contenedores[]"] option')) {
            option.selected = contenedores.includes(Number(option.value));
        }
        form.elements.namedItem('peso_t').value = '20';
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form) });
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        return { status: response.status, aviso: html.querySelector('[role="status"]')?.textContent };
    }, estiba);
    assert.equal(carga.status, 200);
    assert.match(carga.aviso, /2 contenedores asignados al buque correctamente/);
    const planCargado = await evaluate(async id => (await fetch('/api/3d/buque/' + id)).json(), estiba.plan);
    assert.equal(planCargado.celdas.length, 2);
    assert.equal(planCargado.estabilidad.dentro_limite, true);
    await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 900, deviceScaleFactor: 1, mobile: false });
    await go('/m01/' + estiba.plan);
    await waitFor(() => evaluate(() => !!document.querySelector('#buque-3d canvas')), 'buque tras cargar el lote');
    assert(await evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await evaluate(() => document.querySelector('#asignacion-multiple').scrollIntoView({ block: 'start' }));
    captura = await send('Page.captureScreenshot', { format: 'png' });
    await writeFile(path.join(tempBase, 'PTMR-estiba-lotes-escritorio.png'), Buffer.from(captura.data, 'base64'));

    const declaracion = JSON.parse(run('tests/Navegador/fixture.php', { args: ['manifiesto-lote'] }));
    await go('/m04/' + declaracion.visita);
    await evaluate(() => document.querySelector('.manifest-add').scrollIntoView({ block: 'center', behavior: 'instant' }));
    let fotoManifiesto = await send('Page.captureScreenshot', { format: 'png' });
    await writeFile(path.join(tempBase, 'PTMR-manifiesto-multiple-escritorio.png'), Buffer.from(fotoManifiesto.data, 'base64'));
    const declarado = await evaluate(async ({ visita, contenedores }) => {
        const form = document.querySelector('.manifest-add');
        if (!form?.querySelector('select[name="contenedores[]"][multiple]')) throw new Error('Falta la selección múltiple del manifiesto.');
        for (const option of form.querySelectorAll('select[name="contenedores[]"] option')) {
            option.selected = contenedores.includes(Number(option.value));
        }
        const body = new FormData(form);
        body.set('accion', 'agregar');
        const response = await fetch(form.action, { method: 'POST', body });
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        return {
            status: response.status, redirect: response.redirected,
            filas: html.querySelectorAll('#manifiesto-llegada tbody tr').length,
            texto: html.querySelector('#manifiesto-llegada').textContent,
        };
    }, declaracion);
    assert.equal(declarado.status, 200);
    assert.equal(declarado.redirect, true);
    assert.equal(declarado.filas, 2);
    assert.match(declarado.texto, /MLYU0000001/);
    assert.match(declarado.texto, /MLYU0000002/);
    await send('Emulation.setDeviceMetricsOverride', mobile);
    await go('/m04/' + declaracion.visita);
    assert(await evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await evaluate(() => document.querySelector('.manifest-add').scrollIntoView({ block: 'center', behavior: 'instant' }));
    fotoManifiesto = await send('Page.captureScreenshot', { format: 'png' });
    await writeFile(path.join(tempBase, 'PTMR-manifiesto-multiple-movil.png'), Buffer.from(fotoManifiesto.data, 'base64'));

    assert.deepEqual(browser.errors, []);
    console.log('Chrome: acceso móvil, Gate, patio, visor WebGL, EIR, precinto, cobro M09, PDF auténtico y lotes de patio, buque y manifiesto verificados.');
} finally {
    browser?.close();
    for (const { child } of programs.reverse()) child.kill();
    await Promise.all(programs.map(({ done }) => done));
    const resolved = await realpath(temp);
    if (path.dirname(resolved) === tempBase && path.basename(resolved).startsWith('sistema2-web-')) {
        await rm(resolved, { recursive: true, force: true, maxRetries: 8, retryDelay: 250 });
    }
}
