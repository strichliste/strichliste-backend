import { execSync } from 'node:child_process';

// seed articles into the schema the webServer command just created;
// users are created through the UI by the tests
export default function globalSetup() {
    const env = {
        ...process.env,
        DATABASE_URL: 'sqlite:///%kernel.project_dir%/var/e2e.db',
        MQTT_HOST: '',
    };
    const php = (cmd) =>
        execSync(`php -d variables_order=EGPCS ${cmd}`, { env, stdio: 'pipe' });

    php(
        `bin/console dbal:run-sql "INSERT INTO article (name, amount, active, created, usage_count) VALUES ('Club Mate', 150, 1, datetime('now'), 0), ('Beer', 90, 1, datetime('now'), 0)"`,
    );
    // enough to fill more than one page of the buy tab
    const filler = Array.from(
        { length: 25 },
        (_, i) => `('Snack ${i + 10}', 100, 1, datetime('now'), 0)`,
    );
    php(
        `bin/console dbal:run-sql "INSERT INTO article (name, amount, active, created, usage_count) VALUES ${filler.join(', ')}"`,
    );
    php(
        `bin/console dbal:run-sql "INSERT INTO barcode (article_id, barcode, created)
            SELECT id, '12345678', datetime('now') FROM article WHERE name = 'Club Mate'
            UNION SELECT id, '4006381333931', datetime('now') FROM article WHERE name = 'Beer'
            UNION SELECT id, 'AA/001 X', datetime('now') FROM article WHERE name = 'Club Mate'
            UNION SELECT id, 'AA001X', datetime('now') FROM article WHERE name = 'Beer'"`,
    );
    php(
        `bin/console dbal:run-sql "INSERT INTO user (name, balance, disabled, created, updated) VALUES ('Dormant member', 0, 0, datetime('now','-30 days'), NULL)"`,
    );
}
