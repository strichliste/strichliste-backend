import { test, expect } from '@playwright/test';
import { createUser, expectBalance, uniqueName } from './helpers.js';

const phone = {
    viewport: { width: 390, height: 844 },
    screen: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
};

// a camera that films an EAN-13 barcode starting with 4, by default the seeded "Beer"
function fakeCamera({
    denied = false,
    blank = false,
    digits: code = '4006381333931',
} = {}) {
    const digits = [...code].map(Number);
    const L =
        '0001101 0011001 0010011 0111101 0100011 0110001 0101111 0111011 0110111 0001011'.split(
            ' ',
        );
    const R = L.map((bits) => bits.replace(/./g, (bit) => 1 - bit));
    const G = R.map((bits) => [...bits].reverse().join(''));
    const parity = 'LGLLGG'; // for a leading 4
    const left = digits
        .slice(1, 7)
        .map((d, i) => (parity[i] === 'L' ? L : G)[d]);
    const right = digits.slice(7).map((d) => R[d]);
    const bars = `101${left.join('')}01010${right.join('')}101`;

    window.stopped = 0;
    delete window.BarcodeDetector; // like Safari and Firefox, so the library is used
    navigator.mediaDevices.enumerateDevices = async () => [
        { kind: 'videoinput' },
    ];
    navigator.mediaDevices.getUserMedia = async () => {
        if (denied) throw new DOMException('denied', 'NotAllowedError');
        const canvas = document.createElement('canvas');
        canvas.width = 640;
        canvas.height = 480;
        const context = canvas.getContext('2d');
        const draw = () => {
            context.fillStyle = '#fff';
            context.fillRect(0, 0, 640, 480);
            if (blank) return;
            context.fillStyle = '#000';
            [...bars].forEach(
                (bit, i) =>
                    bit === '1' && context.fillRect(130 + i * 4, 120, 4, 240),
            );
        };
        draw();
        setInterval(draw, 50);
        const stream = canvas.captureStream(20);
        const track = stream.getTracks()[0];
        const stop = track.stop.bind(track);
        track.stop = () => {
            window.stopped += 1;
            stop();
        };
        return stream;
    };
}

test.describe('camera scan on a phone', () => {
    test.use(phone);

    for (const tab of ['cash', 'buy']) {
        test(`buys the scanned article from the ${tab} tab`, async ({
            page,
        }) => {
            const external = [];
            page.on('request', (request) => {
                if (
                    /^http/.test(request.url()) &&
                    new URL(request.url()).hostname !== '127.0.0.1'
                )
                    external.push(request.url());
            });
            await page.addInitScript(fakeCamera);
            await createUser(page, uniqueName('camera'));
            await page.goto(`${new URL(page.url()).pathname}?tab=${tab}`);
            await page.getByRole('button', { name: 'Scan a barcode' }).click();
            await expectBalance(page, '-€0.90');
            await expect(page.locator('.user-receipt')).toContainText('Beer');
            await expect(page.getByRole('dialog')).toBeHidden();
            expect(external).toEqual([]);
        });
    }

    test('adds the scanned barcode to an article', async ({ page }) => {
        await page.addInitScript(fakeCamera, { digits: '4029764001807' });
        await page.goto('/articles/add');
        await page.getByLabel('Name').fill(uniqueName('Scanned'));
        await page.getByLabel('Price').fill('1.20');
        await page.getByRole('button', { name: 'Create article' }).click();
        await page.getByRole('button', { name: 'Scan a barcode' }).click();
        await expect(
            page.locator('.chip', { hasText: '4029764001807' }),
        ).toBeVisible();
    });

    test('explains when the camera is not allowed', async ({ page }) => {
        await page.addInitScript(fakeCamera, { denied: true });
        await createUser(page, uniqueName('denied'));
        await page.getByRole('button', { name: 'Scan a barcode' }).click();
        await expect(
            page.getByRole('alert').filter({ hasText: "camera can't be used" }),
        ).toBeVisible();
        await page.getByRole('button', { name: 'Cancel' }).click();
        await expect(page.getByRole('dialog')).toBeHidden();
        await expectBalance(page, '€0.00');
    });

    test('closing the dialog turns the camera off', async ({ page }) => {
        await page.addInitScript(fakeCamera, { blank: true });
        await createUser(page, uniqueName('close'));
        await page.getByRole('button', { name: 'Scan a barcode' }).click();
        await page.waitForFunction(
            () => document.querySelector('.camera-scan__video').srcObject,
        );
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toBeHidden();
        await expect.poll(() => page.evaluate(() => window.stopped)).toBe(1);
        await expectBalance(page, '€0.00');
    });

    test('is hidden without HTTPS or without a camera', async ({ page }) => {
        await createUser(page, uniqueName('nocamera'));
        for (const block of [
            () =>
                Object.defineProperty(navigator, 'mediaDevices', {
                    value: undefined,
                    configurable: true,
                }),
            () =>
                Object.defineProperty(navigator, 'mediaDevices', {
                    value: {
                        getUserMedia() {},
                        enumerateDevices: async () => [],
                    },
                    configurable: true,
                }),
        ]) {
            await page.addInitScript(block);
            await page.reload({ waitUntil: 'networkidle' });
            await expect(page.locator('.camera-scan__open')).toBeHidden();
        }
    });
});

test('camera scan is hidden on a desktop', async ({ page }) => {
    await page.addInitScript(fakeCamera);
    await createUser(page, uniqueName('desktop'));
    await page.reload({ waitUntil: 'networkidle' });
    await expect(page.locator('.camera-scan__open')).toBeHidden();
});
