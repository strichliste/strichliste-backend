import { test, expect } from '@playwright/test';
import { createUser, uniqueName } from './helpers.js';

test.describe('"This is me" on a phone', () => {
    test.use({
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
    });

    test('opens my page first, the list stays reachable', async ({ page }) => {
        const name = uniqueName('me');
        await createUser(page, name);
        const mine = new URL(page.url()).pathname;
        const star = page.getByRole('button', { name: 'This is me' });

        await expect(star).toHaveAttribute('aria-pressed', 'false');
        await star.click();
        await expect(star).toHaveAttribute('aria-pressed', 'true');
        await expect(page.locator('.user-receipt')).toContainText(
            'opens your page',
        );

        await page.goto('/');
        await expect(page).toHaveURL(mine);
        // no jump back to the list on this phone
        await expect(page.locator('body')).toHaveAttribute(
            'data-idle-timeout-value',
            '0',
        );

        await page.getByRole('link', { name: 'Done' }).click();
        await expect(page).toHaveURL('/user/active');
        await expect(
            page.locator('.user-card', { has: page.locator('.user-card__me') }),
        ).toContainText(name);

        await page.goto(mine);
        await star.click();
        await expect(star).toHaveAttribute('aria-pressed', 'false');
        await page.goto('/');
        await expect(page).toHaveURL('/user/active');
    });
});

test('"This is me" is not offered on a large screen', async ({ page }) => {
    await createUser(page, uniqueName('kiosk'));
    await expect(page.locator('.me-star')).toBeHidden();
});
