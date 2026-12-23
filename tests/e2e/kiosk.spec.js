import { test, expect } from '@playwright/test';
import {
    createUser,
    expectBalance,
    pickRecipient,
    uniqueName,
} from './helpers.js';

test('live search includes inactive members and clears on idle', async ({
    page,
}) => {
    await page.clock.install();
    await page.goto('/user/active');
    await expect(page.getByText('Dormant member')).toHaveCount(0);
    await page.locator('#hsearch').fill('dorm');
    await expect(page.getByText('Dormant member')).toBeVisible();
    await page.clock.fastForward(31000);
    await expect(page.locator('#hsearch')).toHaveValue('');
    await expect(page.getByText('Dormant member')).toHaveCount(0);
});

test('idle redirect ignores article queries but protects a cash draft', async ({
    page,
}) => {
    await page.clock.install();
    await createUser(page, uniqueName('idle'));
    await page.getByLabel('Custom amount').fill('2.50');
    await page.locator('h1').click();
    await page.clock.fastForward(31000);
    await expect(page.getByLabel('Custom amount')).toHaveValue('2.50');
    await page.getByRole('link', { name: 'Buy article' }).click();
    await page.locator('#buy-search').fill('cola');
    await page.clock.fastForward(31000);
    await expect(page).toHaveURL(/user\/active$/);
});

test('members open on Cash with the amount between the two actions', async ({
    page,
}) => {
    const name = 'Cash ' + Date.now().toString().slice(-5);
    await createUser(page, name);
    await page.setViewportSize({ width: 800, height: 480 });
    await page.goto('/user/active');
    await page.getByRole('link', { name }).click();
    const tabs = page.locator('.user-tabs a');
    await expect(tabs.first()).toHaveAttribute('aria-current', 'page');
    await expect(tabs.first()).toHaveAccessibleName('Cash');
    await expect(page.locator('.step-card')).toBeInViewport({ ratio: 1 });
    for (const width of [800, 375, 320]) {
        await page.setViewportSize({ width, height: 812 });
        const amount = await page.getByLabel('Custom amount').boundingBox();
        const minus = await page
            .getByRole('button', { name: 'Withdraw', exact: true })
            .boundingBox();
        const plus = await page
            .getByRole('button', { name: 'Deposit', exact: true })
            .boundingBox();
        expect(minus.x + minus.width).toBeLessThan(amount.x);
        expect(plus.x).toBeGreaterThan(amount.x + amount.width);
        expect(amount.y).toBeGreaterThan(
            (await page.locator('#deposit-caption').boundingBox()).y,
        );
        expect(amount.y).toBeLessThan(
            (await page.locator('#dispense-caption').boundingBox()).y,
        );
    }
});

test('cash cannot be booked with Enter or a signed amount', async ({
    page,
}) => {
    await createUser(page, uniqueName('signed'));
    const amount = page.getByLabel('Custom amount');
    const requests = [];
    page.on('request', (request) => {
        if (request.method() === 'POST') requests.push(request.url());
    });
    await amount.fill('2.50');
    await amount.press('Enter');
    await amount.fill('-2.50');
    await amount.press('Enter');
    await page.getByRole('button', { name: 'Deposit', exact: true }).click();
    expect(await amount.evaluate((el) => el.validity.patternMismatch)).toBe(
        true,
    );
    expect(requests).toEqual([]);
    await expectBalance(page, '€0.00');
});

test('over-limit transfers keep the form and can be corrected', async ({
    page,
}) => {
    const recipient = uniqueName('limit-recv');
    await createUser(page, recipient);
    await createUser(page, uniqueName('limit-send'));
    await page.getByRole('link', { name: 'Send money' }).click();
    const form = page.locator('.send-form-wrap');
    await form.getByLabel('Amount').fill('25.00');
    await pickRecipient(form.locator('.ts-wrapper'), recipient);
    await form.getByLabel('Comment (optional)').fill('Pizza');
    await form.getByRole('button', { name: 'Send' }).click();
    await expect(page.locator('.flash--error')).toContainText('€20.00');
    await expectBalance(page, '€0.00');
    await expect(form.getByLabel('Amount')).toHaveValue('25.00');
    await expect(form.locator('.ts-control')).toContainText(recipient);
    await expect(form.getByLabel('Comment (optional)')).toHaveValue('Pizza');
    await form.getByLabel('Amount').fill('5.00');
    await form.getByRole('button', { name: 'Send' }).click();
    await expectBalance(page, '-€5.00');
});

test('duplicate split participants block submission until removed', async ({
    page,
}) => {
    const name = uniqueName('split');
    await createUser(page, name);
    await page.goto('/split-invoice');
    await page.locator('#amount').fill('10,01');
    await pickRecipient(
        page.locator('.split-invoice-grid .ts-wrapper'),
        'Dormant member',
    );
    const picks = page.locator('.participants__row .ts-wrapper');
    await pickRecipient(picks.first(), name);
    await page.getByRole('button', { name: 'Add participant' }).click();
    await pickRecipient(picks.nth(1), name);
    await expect(page.locator('#split-preview')).toContainText(
        'already included',
    );
    await expect(page.getByRole('button', { name: 'Submit' })).toBeDisabled();
    await page.locator('.participants__remove').last().click();
    await expect(page.locator('#split-preview')).toContainText('€10.01');
    await expect(page.getByRole('button', { name: 'Submit' })).toBeEnabled();
});

test('scanning directly from Cash opens the purchase receipt', async ({
    page,
}) => {
    await createUser(page, uniqueName('scan-cash'));
    await page.reload();
    await page.keyboard.type('12345678');
    await page.keyboard.press('Enter');
    await expectBalance(page, '-€1.50');
    await expect(page.locator('.user-receipt')).toContainText('Club Mate');
    await expect(page.locator('.buy-tab')).toBeVisible();
});

test('scanner pauses in fields and resumes after a purchase', async ({
    page,
}) => {
    await page.clock.install();
    await createUser(page, uniqueName('scanner'));
    await page.getByRole('link', { name: 'Buy article' }).click();
    await page.locator('#buy-search').focus();
    await page.keyboard.type('12345678');
    await page.keyboard.press('Enter');
    await expect(page.locator('#buy-search')).toHaveValue('12345678');
    await expectBalance(page, '€0.00');
    await page.locator('h1').click();
    await page.keyboard.type('12345678');
    await page.keyboard.press('Enter');
    await expectBalance(page, '-€1.50');
    await expect(page.locator('.user-receipt')).toContainText('Club Mate');
    await page.clock.fastForward(500);
    await page.keyboard.type('12345678');
    await page.keyboard.press('Enter');
    await expectBalance(page, '-€3.00');
});

test('a scan never presses the focused button', async ({ page }) => {
    await createUser(page, uniqueName('scan-focus'));
    const posts = [];
    page.on('request', (request) => {
        if (request.method() === 'POST') {
            posts.push(new URLSearchParams(request.postData()).get('barcode'));
        }
    });
    const scan = async (target, code) => {
        await target.focus();
        await page.keyboard.type(code);
        await page.keyboard.press('Enter');
    };
    const cash = page.getByRole('link', { name: 'Cash' });
    const receipt = page.locator('.user-receipt');

    await scan(page.locator('.step-btn--green').first(), '12345678');
    await expectBalance(page, '-€1.50');
    await cash.click();
    await scan(page.locator('.step-btn--red').first(), '12345678');
    await expectBalance(page, '-€3.00');
    await scan(page.locator('.receipt-undo'), 'AA/001 X');
    await expectBalance(page, '-€4.50');
    await expect(receipt).toContainText('Club Mate');
    await scan(page.getByRole('button', { name: /Club Mate/ }), 'AA001X');
    await expect(receipt).toContainText('Beer');
    await expectBalance(page, '-€5.40');
    expect(posts).toEqual(['12345678', '12345678', 'AA/001 X', 'AA001X']);

    await page.locator('.receipt-undo').press('Enter');
    await expectBalance(page, '-€4.50');
    await cash.click();
    await page.locator('.step-btn--green').first().press('Space');
    await expectBalance(page, '-€4.00');
});

test('a damaged scan cannot buy a partial match or activate a button', async ({
    page,
}) => {
    await page.clock.install();
    await createUser(page, uniqueName('scan-invalid'));
    await page.locator('.step-btn--green').first().focus();
    // Dropping the unreadable key or restarting after it would both be unsafe.
    await page.keyboard.type('1234');
    await page.keyboard.press('F2');
    await page.keyboard.type('5678');
    await page.keyboard.press('Enter');
    await page.keyboard.type('AA');
    await page.keyboard.press('Escape');
    await page.keyboard.type('12345678');
    await page.keyboard.press('Enter');

    // A real Enter after the scanner timeout still activates the button.
    await page.locator('.step-btn--red').first().focus();
    await page.keyboard.type('12345678');
    await page.clock.fastForward(250);
    await page.keyboard.press('Enter');
    await expectBalance(page, '-€0.50');
});

test('scanning still works right after tapping an article', async ({
    page,
}) => {
    await createUser(page, uniqueName('tap-scan'));
    await page.getByRole('link', { name: 'Buy article' }).click();
    await page.getByRole('button', { name: /Beer/ }).click();
    await expect(page.locator('.user-receipt')).toContainText('Beer');
    await page.keyboard.type('12345678');
    await page.keyboard.press('Enter');
    await expect(page.locator('.user-receipt')).toContainText('Club Mate');
});

test('a favorite is bought and undone without leaving Cash', async ({
    page,
}) => {
    await createUser(page, uniqueName('fav'));
    await expect(page.locator('.favorites')).toHaveCount(0);
    await page.getByRole('link', { name: 'Buy article' }).click();
    await page.getByRole('button', { name: /Club Mate/ }).click();
    await expectBalance(page, '-€1.50');
    await page.getByRole('link', { name: 'Cash' }).click();
    await page.locator('.favorites button').click();
    await expectBalance(page, '-€3.00');
    await page.getByRole('button', { name: 'Undo', exact: true }).click();
    await expectBalance(page, '-€1.50');
    await expect(page.locator('.step-card')).toBeVisible();
});

test('phone double tap keeps the item stationary and Undo visible', async ({
    page,
}) => {
    await page.setViewportSize({ width: 375, height: 667 });
    await createUser(page, 'Tap' + Date.now());
    await page.getByRole('link', { name: 'Buy', exact: true }).click();
    const tile = page.getByRole('button', { name: /Club Mate/ });
    const old = await tile.boundingBox();
    await page.mouse.dblclick(old.x + old.width / 2, old.y + old.height / 2);
    await expectBalance(page, '-€1.50');
    await expect(page.locator('.receipt-undo')).toBeInViewport({ ratio: 1 });
    expect(await tile.boundingBox()).toEqual(old);
    await page.locator('.receipt-undo').click();
    await expectBalance(page, '€0.00');
    await expect(page.locator('.transaction-row')).toHaveCount(1);
});

test.describe('plain HTML forms', () => {
    test.use({ javaScriptEnabled: false });
    test('purchase and undo work without scripts and custom cash still needs a direction', async ({
        page,
    }) => {
        await createUser(page, uniqueName('fallback'));
        await page.getByRole('link', { name: 'Buy article' }).click();
        await page.getByLabel('Barcode', { exact: true }).fill('12345678');
        await page.locator('.buy-tab__scan button').click();
        await expectBalance(page, '-€1.50');
        await page.locator('.receipt-undo').click();
        await expectBalance(page, '€0.00');
        await page.getByRole('link', { name: 'Cash' }).click();
        await page.getByLabel('Custom amount').fill('2.50');
        await page.getByLabel('Custom amount').press('Enter');
        await expectBalance(page, '€0.00');
        await page
            .getByRole('button', { name: 'Withdraw', exact: true })
            .click();
        await expectBalance(page, '-€2.50');
    });
    test('exact split preview without scripts never commits transfers', async ({
        page,
    }) => {
        const payer = uniqueName('payer');
        await createUser(page, payer);
        await page.goto('/split-invoice');
        await page.locator('#amount').fill('5.01');
        await page.locator('#recipient').selectOption({ label: payer });
        await page
            .locator('.participants__row select')
            .first()
            .selectOption({ label: 'Dormant member' });
        await page.getByRole('button', { name: 'Add participant' }).click();
        await page
            .locator('.participants__row select')
            .last()
            .selectOption({ label: payer });
        await page.getByRole('button', { name: 'Preview shares' }).click();
        await expect(page.locator('.participants__share')).toHaveText([
            '€2.51',
            '€2.50',
        ]);
        await expect(page.locator('#split-preview')).toContainText('€2.51');
        await page.getByRole('button', { name: 'Submit' }).click();
        await expectBalance(page, '+€2.51');
    });
});
