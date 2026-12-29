import assert from 'node:assert/strict'
import { execFileSync, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { once } from 'node:events'
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs'
import { createServer } from 'node:net'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'
import { chromium } from 'playwright-core'
import { checkExperience } from './experience.mjs'

assert(existsSync('public/build/manifest.json') && !existsSync('public/hot'), 'Stop Vite dev and run npm run build first')
const host = '127.0.0.1'
const probe = createServer().listen(0, host)
await once(probe, 'listening')
const address = host + ':' + probe.address().port
probe.close()
await once(probe, 'close')
const base = 'http://' + address
const temp = mkdtempSync(join(tmpdir(), 'medora-browser-'))
const storage = join(temp, 'storage')
const vault = join(storage, 'app/private')
const env = {
  ...process.env, APP_ENV: 'local', APP_DEBUG: 'false', APP_URL: base,
  APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
  APP_CONFIG_CACHE: join(temp, 'config.php'), LARAVEL_STORAGE_PATH: storage,
  CREDENTIALS_ROOT: join(vault, 'credentials'), DB_CONNECTION: 'sqlite',
  DATABASE_URL: 'null', DB_DATABASE: join(temp, 'demo.sqlite'), BCRYPT_ROUNDS: '4',
  SESSION_DRIVER: 'file', SESSION_SECURE_COOKIE: 'false', SESSION_DOMAIN: 'null',
  VIEW_COMPILED_PATH: join(storage, 'framework/views'), MAIL_MAILER: 'array', BREVO_API_KEY: '', MEDORA_UPLOADS_DISK: 'local',
  CACHE_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync',
}
const options = { env, windowsHide: true, stdio: 'ignore' }
let browser, server
try {
  for (const folder of ['framework/views', 'framework/sessions', 'framework/cache/data', 'logs', 'app/private']) {
    mkdirSync(join(storage, folder), { recursive: true })
  }
  writeFileSync(env.DB_DATABASE, '')
  execFileSync('php', ['-r', `
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
    if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.url')
        || config('database.connections.sqlite.database') !== getenv('DB_DATABASE')
        || storage_path() !== getenv('LARAVEL_STORAGE_PATH')
        || config('filesystems.disks.credentials.root') !== getenv('CREDENTIALS_ROOT')) exit(1);
  `], options)
  execFileSync('php', ['artisan', 'migrate', '--seed', '--no-interaction'], options)
  const logins = readdirSync(vault).find(file => file.startsWith('medora-demo-'))
  const accounts = new Map(readFileSync(join(vault, logins), 'utf8').trim().split(/\r?\n/).slice(2).map(row => row.split(' | ')))
  // Read the isolated array mailer after Laravel runs its deferred callbacks.
  const testRouter = join(temp, 'browser-router.php')
  writeFileSync(testRouter, String.raw`<?php
    // PHP's built-in server may omit process variables from the superglobals Laravel reads.
    $_SERVER['LARAVEL_STORAGE_PATH'] = $_ENV['LARAVEL_STORAGE_PATH'] = getenv('LARAVEL_STORAGE_PATH');
    if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/forgot-password'
        && $_SERVER['REQUEST_METHOD'] === 'POST') {
        register_shutdown_function(function () {
            if (config('mail.default') !== 'array' || config('services.brevo.key')
                || storage_path() !== getenv('LARAVEL_STORAGE_PATH')) return;
            foreach (app('mailer')->getSymfonyTransport()->messages() as $mail) {
                $html = $mail->getOriginalMessage()->getHtmlBody();
                if (preg_match('/>([0-9]{6})<\/div>/', $html, $match)) {
                    file_put_contents(storage_path('app/private/recovery.fixture'), $match[1]);
                }
            }
        });
    }
    return require getcwd().'/../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
  `)
  server = spawn('php', ['-S', address, testRouter],
    { ...options, cwd: 'public' })
  for (let i = 0; i < 60; i++) {
    assert.equal(server.exitCode, null, 'Isolated PHP server stopped')
    if (await fetch(base + '/up').then(r => r.ok).catch(() => false)) break
    await delay(100)
  }
  const executablePath = process.env.BROWSER_PATH
  browser = await chromium.launch(executablePath ? { executablePath } : {
    channel: process.platform === 'win32' ? 'msedge' : 'chrome',
  })
  const errors = []
  for (const [role, lang, width, routes] of [
    ['admin', 'ar', 1366, ['/admin', '/admin/organizations', '/admin/clinics']],
    ['patient', 'ar', 390, ['/dashboard', '/doctors', '/appointments', '/appointments/new', '/records', '/notifications', '/profile']],
    ['doctor', 'en', 1366, ['/appointments', '/profile']],
    ['manager', 'ar', 1366, ['/desk']],
    ['reception', 'en', 390, ['/desk']],
  ]) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce' })
    await context.addCookies([{ name: 'dw_language', value: lang, url: base }])
    const page = await context.newPage()
    page.setDefaultTimeout(30000)
    page.setDefaultNavigationTimeout(90000)
    page.on('pageerror', error => errors.push(role + ': ' + error.message))
    page.on('response', r => {
      // Inertia hands navigation to the full Filament document with a 409 location response.
      if (r.status() === 409 && r.headers()['x-inertia-location'] === base + '/admin') return
      if (r.url().startsWith(base + '/') && r.status() >= 400) errors.push(r.status() + ' ' + new URL(r.url()).pathname)
    })
    const check = async (path, selector = 'main h1') => {
      await page.locator(selector).first().waitFor()
      await page.evaluate(() => document.fonts.ready)
      assert.equal(new URL(page.url()).pathname, path)
      assert.equal(await page.locator('html').getAttribute('dir'), lang === 'ar' ? 'rtl' : 'ltr')
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)
      assert(overflow <= 1, path + ' exceeds viewport by ' + overflow + 'px')
    }
    if (role === 'patient' || role === 'doctor') {
      await page.goto(base)
      await check('/', '#welcome-title')
      await checkExperience(page, '/', role, check)
    }
    if (role === 'patient' || role === 'doctor') {
      for (const path of ['/reset-password','/forgot-password']) {
        await page.goto(base + path)
        await check(path, '#security-title')
      }
    }
    if (role === 'patient') {
      const email = 'patient@demo.medora.test'
      const password = randomBytes(16).toString('hex')
      await page.goto(base + '/login')
      await page.locator('.forgot').click()
      await check('/forgot-password', '#security-title')
      await page.locator('form input[type=email]').fill(email)
      await page.locator('form button.btn').click()
      await check('/forgot-password/code', '#security-code')
      await page.locator('.address a').click()
      await check('/forgot-password', 'input[type=email]')
      await page.locator('form input[type=email]').fill(email)
      await page.locator('form button.btn').click()
      await check('/forgot-password/code', '#security-code')
      await page.reload()
      const code = readFileSync(join(vault, 'recovery.fixture'), 'utf8')
      assert(/^\d{6}$/.test(code))
      await page.locator('#security-code').fill(code.replace(/\d/g, n => '٠١٢٣٤٥٦٧٨٩'[Number(n)]))
      await page.locator('form button.btn').click()
      await page.locator('input[autocomplete=new-password], form [role=alert]').first().waitFor({ timeout: 90000 })
      await check('/forgot-password/new', 'input[autocomplete=new-password]')
      const fields = page.locator('input[autocomplete="new-password"]')
      await fields.nth(0).fill(password)
      await fields.nth(1).fill(password)
      await page.locator('form button.btn').click()
      await page.waitForURL(base + '/login')
      accounts.set(email, password)
      console.log('Single-use password reset reached sign-in')
    }
    await page.goto(base + '/login')
    await check('/login', '#account-title')
    const email = role + '@demo.medora.test'
    assert(accounts.has(email))
    await page.locator('form input[type=email]').fill(email)
    await page.locator('#password').fill(accounts.get(email))
    const start = Date.now()
    await page.locator('form button.btn').click()
    try {
      await page.waitForURL(base + routes[0], { waitUntil: 'domcontentloaded' })
    } catch (error) {
      console.error('Sign-in failed', role, new URL(page.url()).pathname, errors)
      throw error
    }
    console.log(role, 'signed in after', Date.now() - start, 'ms')
    for (const path of routes) {
      if (path !== routes[0]) await page.goto(base + path, { waitUntil: 'domcontentloaded' })
      await check(path, path === '/admin' ? '.dw-overview' : 'main h1')
      await checkExperience(page, path, role, check)
      if (path === '/desk') assert.equal(await page.locator('.desk-tabs').count(), role === 'manager' ? 1 : 0)
    }
    await context.close()
    console.log(role, lang, width, routes.join(' '))
  }
  assert.deepEqual(errors, [])
} finally {
  await browser?.close()
  if (server && server.exitCode === null) {
    const stopped = once(server, 'exit')
    server.kill()
    await stopped
  }
  rmSync(temp, { recursive: true, force: true, maxRetries: 3 })
}
