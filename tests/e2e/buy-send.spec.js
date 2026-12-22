import { test, expect } from '@playwright/test';
import {
    createUser,
    expectBalance,
    pickRecipient,
    uniqueName,
} from './helpers.js';

test.describe('buying and sending', () => {
    test('buy an article from the buy tab, with the search filter', async ({
        page,
    }) => {
        await createUser(page, uniqueName('buyer'));
        await page.getByRole('link', { name: 'Buy article' }).click();

        await expect(
            page.getByRole('link', { name: 'Buy article' }),
        ).toHaveAttribute('aria-current', 'page');
        const filter = page.getByPlaceholder('search for article');
        await expect(filter).toBeVisible(); // revealed by JS, hidden without it
        await filter.fill('missing');
        await expect(page.getByText('No matching articles')).toBeVisible();
        await page.getByRole('button', { name: 'Clear' }).click();
        await filter.fill('club');
        await expect(page.getByRole('button', { name: /Beer/ })).toBeHidden();

        await page.getByRole('button', { name: /Club Mate/ }).click();
        await expect(page.locator('.flash--success')).toContainText(
            'Bought Club Mate.',
        );
        await expectBalance(page, '-€1.50');
        await expect(filter).toHaveValue('club');
        await expect(page.locator('.user-receipt')).toContainText('-€1.50');
        await page.getByRole('button', { name: 'Undo', exact: true }).click();
        await expectBalance(page, '€0.00');
        await expect(filter).toBeVisible();
        await page.getByRole('link', { name: 'Done' }).click();
        await expect(page).toHaveURL(/user\/active$/);
    });

    test('more articles are revealed on demand, but search finds all', async ({
        page,
    }) => {
        await createUser(page, uniqueName('more'));
        const recent = page.locator('.recent-tx');
        const before = await recent.boundingBox();
        await page.getByRole('link', { name: 'Buy article' }).click();
        const tiles = page.locator('.buy-tab__tile:visible');
        await expect(tiles).toHaveCount(20);
        const after = await recent.boundingBox();
        expect([after.x, after.width]).toEqual([before.x, before.width]);

        await page.getByPlaceholder('search for article').fill('snack 34');
        await expect(tiles).toHaveText([/Snack 34/]);
        await page.getByRole('button', { name: 'Clear' }).click();
        await expect(tiles).toHaveCount(20);

        const more = page.getByRole('button', { name: 'Show more' });
        await more.click();
        await expect(more).toBeHidden();
        expect(await tiles.count()).toBeGreaterThan(20);
    });

    test('send money to another user with a note', async ({ page }) => {
        const recipient = uniqueName('recv');
        const sender = uniqueName('send');
        await createUser(page, recipient);
        await createUser(page, sender);

        await page.getByRole('link', { name: 'Send money' }).click();
        // scope to the send composer — the quick-action card labels an "Amount" too
        const form = page.locator('.send-form-wrap');
        await form.getByLabel('Amount').fill('2.50');
        await pickRecipient(
            form.locator('.send-form__recipient.ts-wrapper'),
            recipient,
        );
        await form.getByLabel('Comment (optional)').fill('pizza');
        await form.getByRole('button', { name: 'Send' }).click();

        await expect(page.locator('.flash--success')).toContainText(
            `Transferred to ${recipient}.`,
        );
        await expectBalance(page, '-€2.50');
        await expect(page.locator('.transaction-row').first()).toContainText(
            'pizza',
        );

        await page.goto('/user/active');
        await page.getByRole('link', { name: recipient }).click();
        await expectBalance(page, '+€2.50');
        await expect(page.locator('.transaction-row').first()).toContainText(
            sender,
        );
    });
});
