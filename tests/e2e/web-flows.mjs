/**
 * Suite E2E Headless Chromium para ClassGo Web + API + Mailpit (BD local QA).
 *
 * Regla D5: SOLO corre contra localhost / 127.0.0.1 y cuentas QA (@classgo.test).
 * Uso: node tests/e2e/web-flows.mjs
 */

import puppeteer from 'puppeteer-core';
import assert from 'node:assert/strict';

const BASE_URL = (process.env.E2E_BASE_URL || 'http://127.0.0.1:8080').replace(/\/$/, '');
const MAILPIT_URL = (process.env.E2E_MAILPIT_URL || 'http://127.0.0.1:8025').replace(/\/$/, '');
const CHROMIUM_PATH = process.env.E2E_CHROMIUM || '/usr/bin/chromium';
const QA_PASSWORD = process.env.E2E_QA_PASSWORD || 'ClassGoTest123!';

// Guardrail duro (Regla D5): nunca permitir apuntar a staging ni producción
const parsedBase = new URL(BASE_URL);
if (!['localhost', '127.0.0.1'].includes(parsedBase.hostname)) {
    console.error(`❌ Bloqueado por seguridad: E2E solo puede ejecutarse en localhost/127.0.0.1 (recibido: ${BASE_URL})`);
    process.exit(1);
}

const results = [];

async function runCase(name, fn) {
    const start = Date.now();
    try {
        await fn();
        const ms = Date.now() - start;
        results.push({ name, ok: true, ms });
        console.log(`  ✓ ${name} (${ms}ms)`);
    } catch (err) {
        const ms = Date.now() - start;
        results.push({ name, ok: false, ms, error: err?.message || String(err) });
        console.error(`  ⨯ ${name} (${ms}ms)\n    ${err?.message || err}`);
    }
}

async function withIsolatedPage(browser, fn) {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    try {
        return await fn(page);
    } finally {
        await context.close();
    }
}

async function loginWeb(page, email, password) {
    await page.goto(`${BASE_URL}/login`, { waitUntil: 'networkidle2', timeout: 30000 });
    await page.waitForSelector('input[wire\\:model="form.email"]', { timeout: 15000 });

    await page.evaluate(() => {
        const emailEl = document.querySelector('input[wire\\:model="form.email"]');
        const passEl = document.querySelector('#login-password');
        if (emailEl) emailEl.value = '';
        if (passEl) passEl.value = '';
    });

    await page.type('input[wire\\:model="form.email"]', email, { delay: 10 });
    await page.type('#login-password', password, { delay: 10 });

    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 30000 }),
        page.click('form[wire\\:submit\\.prevent="login"] button[type="submit"]'),
    ]);

    assert.ok(!page.url().endsWith('/login'), `Login falló para ${email}, sigue en ${page.url()}`);
}

async function main() {
    console.log(`\n🚀 ClassGo E2E Browser Suite -> ${BASE_URL} (Mailpit: ${MAILPIT_URL})\n`);

    const browser = await puppeteer.launch({
        executablePath: CHROMIUM_PATH,
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
    });

    let qaTutorId = null;

    try {
        // 1) Home + Mailpit + Seguridad API sin sesión
        await runCase('Home carga sin 500, Mailpit responde y rutas API críticas rechazan 401 sin token', async () => {
            await withIsolatedPage(browser, async (page) => {
                const res = await page.goto(BASE_URL, { waitUntil: 'domcontentloaded', timeout: 30000 });
                assert.equal(res.status(), 200, `Home devolvió HTTP ${res.status()}`);
                const html = await page.content();
                assert.ok(!html.includes('Whoops! There was an error'), 'Home mostró página de error Laravel');
            });

            const mailpitRes = await fetch(`${MAILPIT_URL}/api/v1/messages`);
            assert.equal(mailpitRes.status, 200, `Mailpit devolvió HTTP ${mailpitRes.status}`);

            for (const [method, endpoint] of [
                ['POST', '/api/slot-bookings'],
                ['GET', '/api/tutor-requests'],
                ['POST', '/api/notify-massive'],
                ['POST', '/api/tutor/slots'],
            ]) {
                const apiRes = await fetch(`${BASE_URL}${endpoint}`, {
                    method,
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                    body: method === 'POST' ? '{}' : undefined,
                });
                assert.equal(apiRes.status, 401, `${method} ${endpoint} devolvió ${apiRes.status} (esperado 401)`);
            }
        });

        // 2) Ciclo API REST autenticado real (Sanctum contra MySQL local) — también resuelve qaTutorId real
        await runCase('API Sanctum real: login tutor -> /api/tutor-requests -> FCM metadata -> guard Calendar 422', async () => {
            const loginRes = await fetch(`${BASE_URL}/api/login`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ email: 'tutor1@classgo.test', password: QA_PASSWORD }),
            });
            assert.equal(loginRes.status, 200, `/api/login devolvió HTTP ${loginRes.status}`);
            const loginData = await loginRes.json();
            const token = loginData?.data?.token || loginData?.token;
            const tutorId = loginData?.data?.user?.id || loginData?.user?.id;
            assert.ok(token, 'No se recibió token Sanctum en /api/login');
            assert.ok(tutorId, 'No se recibió user.id en /api/login');
            qaTutorId = tutorId;

            // 2.a) GET /api/tutor-requests
            const inboxRes = await fetch(`${BASE_URL}/api/tutor-requests`, {
                headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
            });
            assert.equal(inboxRes.status, 200, `/api/tutor-requests devolvió HTTP ${inboxRes.status}`);
            const inboxData = await inboxRes.json();
            assert.equal(inboxData.success, true);
            assert.equal(inboxData.role, 'tutor', `Rol esperado 'tutor', recibido '${inboxData.role}'. Ejecuta local:prepare-test-db --force.`);

            // 2.b) POST /api/update-fcm-token con observabilidad (platform + app_version) y limpieza posterior
            const testFcmToken = `e2e_local_qa_tok_${Date.now()}`;
            const fcmRes = await fetch(`${BASE_URL}/api/update-fcm-token`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    Authorization: `Bearer ${token}`,
                },
                body: JSON.stringify({
                    fcm_token: testFcmToken,
                    platform: 'android',
                    app_version: '2.0.32-e2e',
                }),
            });
            assert.equal(fcmRes.status, 200, `/api/update-fcm-token devolvió HTTP ${fcmRes.status}`);

            await fetch(`${BASE_URL}/api/detach-fcm-token`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    Authorization: `Bearer ${token}`,
                },
                body: JSON.stringify({ fcm_token: testFcmToken }),
            });

            // 2.c) Regla D3: activar disponibilidad sin Google Calendar -> 422 google_calendar_required
            const availRes = await fetch(`${BASE_URL}/api/user/${tutorId}/tutoring-availability`, {
                method: 'PUT',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    Authorization: `Bearer ${token}`,
                },
                body: JSON.stringify({ available_for_tutoring: 1 }),
            });
            assert.equal(availRes.status, 422, `Activar disponibilidad sin Calendar devolvió ${availRes.status} (esperado 422)`);
            const availData = await availRes.json();
            assert.equal(availData.google_calendar_required, true);

            // 2.d) Tutor no puede invocar /api/notify-massive -> 403
            const notifyRes = await fetch(`${BASE_URL}/api/notify-massive`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    Authorization: `Bearer ${token}`,
                },
                body: JSON.stringify({ title: 'Test', body: 'Blocked' }),
            });
            assert.equal(notifyRes.status, 403, `Tutor en /api/notify-massive devolvió ${notifyRes.status} (esperado 403)`);
        });

        // 3) Flujo Web Estudiante QA (contexto aislado)
        await runCase('Login Estudiante QA, panel /student/tutorias y horarios-multi JSON válido', async () => {
            await withIsolatedPage(browser, async (page) => {
                await loginWeb(page, 'estudiante1@classgo.test', QA_PASSWORD);

                const tutoriasRes = await page.goto(`${BASE_URL}/student/tutorias`, { waitUntil: 'networkidle2', timeout: 30000 });
                assert.equal(tutoriasRes.status(), 200, `/student/tutorias devolvió HTTP ${tutoriasRes.status()}`);
                assert.ok(page.url().includes('/student/tutorias'), `Estudiante fue redirigido inesperadamente a ${page.url()}`);
                const bodyText = await page.evaluate(() => document.body.innerText);
                assert.ok(!bodyText.includes('Solicitudes de tutoría directa'), 'El estudiante no debe ver la bandeja exclusiva de tutor');

                // Verificar endpoint de horarios multi autenticado en sesión Web usando el ID real de tutor1 QA
                const targetTutorId = qaTutorId || 2;
                const slotsJson = await page.evaluate(async (tid) => {
                    const r = await fetch(`/student/booking/horarios-multi/${tid}`, { headers: { Accept: 'application/json' } });
                    const raw = await r.text();
                    try {
                        return { status: r.status, url: r.url, body: JSON.parse(raw), raw: null };
                    } catch {
                        return { status: r.status, url: r.url, body: null, raw: raw.slice(0, 140) };
                    }
                }, targetTutorId);

                assert.ok(slotsJson.body, `horarios-multi devolvió no-JSON (HTTP ${slotsJson.status}, url=${slotsJson.url}): ${slotsJson.raw}`);
                assert.equal(slotsJson.status, 200, `horarios-multi devolvió HTTP ${slotsJson.status}`);
                assert.equal(slotsJson.body.success, true, 'horarios-multi no devolvió success: true');
            });
        });

        // 4) Flujo Web Tutor QA + Banner Google Calendar (Regla D3, contexto aislado)
        await runCase('Login Tutor QA, panel /tutor/tutorias y aviso de Google Calendar', async () => {
            await withIsolatedPage(browser, async (page) => {
                await loginWeb(page, 'tutor1@classgo.test', QA_PASSWORD);

                const res = await page.goto(`${BASE_URL}/tutor/tutorias`, { waitUntil: 'networkidle2', timeout: 30000 });
                assert.equal(res.status(), 200, `/tutor/tutorias devolvió HTTP ${res.status()}`);
                assert.ok(page.url().includes('/tutor/tutorias'), `Tutor fue redirigido inesperadamente a ${page.url()}`);
                const text = await page.evaluate(() => document.body.innerText);
                assert.ok(
                    text.includes('Google Calendar'),
                    'El tutor QA sin Google Calendar debe ver el banner persistente de Google Calendar (Regla D3)'
                );
            });
        });

        // 5) Flujo Web Admin QA + Panel Push en Modo Local Seguro (contexto aislado)
        await runCase('Login Admin QA, /admin/tutorias y /admin/notificaciones-push en modo local seguro', async () => {
            await withIsolatedPage(browser, async (page) => {
                await loginWeb(page, 'admin@classgo.test', QA_PASSWORD);

                const res = await page.goto(`${BASE_URL}/admin/tutorias`, { waitUntil: 'networkidle2', timeout: 30000 });
                assert.equal(res.status(), 200, `/admin/tutorias devolvió HTTP ${res.status()}`);
                assert.ok(page.url().includes('/admin/tutorias'), `Admin fue redirigido inesperadamente a ${page.url()}`);

                const pushRes = await page.goto(`${BASE_URL}/admin/notificaciones-push`, { waitUntil: 'networkidle2', timeout: 30000 });
                assert.equal(pushRes.status(), 200, `/admin/notificaciones-push devolvió HTTP ${pushRes.status()}`);
                const pushText = await page.evaluate(() => document.body.innerText);
                assert.ok(
                    pushText.includes('Modo LOCAL Seguro'),
                    'El panel Admin Push debe mostrar el aviso de Modo LOCAL Seguro en entorno local'
                );
            });
        });
    } finally {
        await browser.close();
    }

    const passed = results.filter(r => r.ok).length;
    const failed = results.filter(r => !r.ok).length;
    console.log(`\n📊 Resultado E2E: ${passed} passed, ${failed} failed\n`);
    process.exit(failed > 0 ? 1 : 0);
}

main().catch((err) => {
    console.error('❌ Error fatal en E2E:', err);
    process.exit(1);
});
