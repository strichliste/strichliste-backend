<?php

namespace App\Tests\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class UserCommandsTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        foreach (['rich' => 5000, 'zero' => 0, 'small' => -50, 'debt' => -600] as $name => $balance) {
            $this->em->persist(new User()->setName($name)->setBalance($balance));
        }
        $this->em->flush();
    }

    public function testStatusTrueActivatesAndFalseDeactivates(): void
    {
        self::assertStringContainsString('deactivated', $this->execute('app:user:status', ['userId' => 'rich', 'active' => 'false'])->getDisplay());
        self::assertSame(['rich'], $this->disabledUsers());

        self::assertStringContainsString('has been activated', $this->execute('app:user:status', ['userId' => 'rich', 'active' => 'true'])->getDisplay());
        self::assertSame([], $this->disabledUsers());

        self::assertSame(Command::INVALID, $this->execute('app:user:status', ['userId' => 'rich', 'active' => 'yes'])->getStatusCode());
        self::assertSame([], $this->disabledUsers());
    }

    /**
     * @param array<string, string> $options
     * @param list<string>          $expected
     */
    #[DataProvider('balanceLimits')]
    public function testCleanupHonoursBalanceLimits(array $options, array $expected): void
    {
        $this->execute('app:user:cleanup', $options + ['--confirm' => true]);

        self::assertSame($expected, $this->disabledUsers());
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function balanceLimits(): iterable
    {
        yield 'no limits: only empty accounts' => [[], ['zero']];
        yield 'negative maximum' => [['--maxBalance' => '-100'], ['debt']];
        yield 'negative minimum' => [['--minBalance' => '-100'], ['rich', 'small', 'zero']];
        yield 'zero maximum' => [['--maxBalance' => '0'], ['debt', 'small', 'zero']];
        yield 'range' => [['--minBalance' => '-100', '--maxBalance' => '100'], ['small', 'zero']];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function execute(string $command, array $input): CommandTester
    {
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester(new Application(self::$kernel)->find($command));
        $tester->execute($input);

        return $tester;
    }

    /**
     * @return list<string>
     */
    private function disabledUsers(): array
    {
        $this->em->clear();
        $names = array_map(static fn (User $user) => (string) $user->getName(), $this->em->getRepository(User::class)->findBy(['disabled' => true]));
        sort($names);

        return $names;
    }
}
