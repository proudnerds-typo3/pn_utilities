<?php

declare(strict_types=1);

namespace Proudnerds\Utilities\Tests\Functional\Service;

use Proudnerds\Utilities\Domain\ManagedUser;
use Proudnerds\Utilities\Service\BackendUserManager;
use Proudnerds\Utilities\Service\BackendUserSwitcher;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Session\SessionManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class BackendUserSwitcherTest extends FunctionalTestCase
{
    private const FIXTURES = __DIR__ . '/../Fixtures/';
    private const MANAGER = 2;
    private const EDITOR = 3;

    protected array $testExtensionsToLoad = [
        'proudnerds/pn-utilities',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'pn_utilities' => [
                'userManagement' => '1',
                'switchUser' => '1',
            ],
        ],
    ];

    private BackendUserAuthentication $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(self::FIXTURES . 'be_groups.csv');
        $this->importCSVDataSet(self::FIXTURES . 'be_users.csv');
        $this->actor = $this->setUpBackendUser(self::MANAGER);
    }

    public function testSessionBelongsToTargetAndRemembersManager(): void
    {
        self::assertTrue($this->switcher()->switchTo($this->managedUser(self::EDITOR), $this->actor));

        $session = $this->storedSession();
        self::assertSame(self::EDITOR, (int)$session['ses_userid']);
        self::assertSame(self::MANAGER, $this->actor->getSession()->get('backuserid'));
    }

    public function testSwitchIsLoggedForManager(): void
    {
        $this->switcher()->switchTo($this->managedUser(self::EDITOR), $this->actor);

        $log = $this->get(ConnectionPool::class)->getConnectionForTable('sys_log')
            ->select(['userid', 'details', 'log_data'], 'sys_log', ['type' => 255])
            ->fetchAssociative();
        self::assertIsArray($log);
        self::assertSame(self::MANAGER, (int)$log['userid']);
        self::assertStringContainsString('switched to user', (string)$log['details']);
        self::assertStringContainsString('editor', (string)$log['log_data']);
    }

    public function testRefusesDisabledUser(): void
    {
        self::assertFalse($this->switcher()->switchTo($this->managedUser(8), $this->actor));
        self::assertSame(self::MANAGER, (int)$this->storedSession()['ses_userid']);
    }

    public function testRefusesWhileAlreadySwitched(): void
    {
        $this->actor->getSession()->set('backuserid', 1);

        self::assertFalse($this->switcher()->switchTo($this->managedUser(self::EDITOR), $this->actor));
        self::assertSame(self::MANAGER, (int)$this->storedSession()['ses_userid']);
    }

    private function switcher(): BackendUserSwitcher
    {
        return $this->get(BackendUserSwitcher::class);
    }

    private function managedUser(int $uid): ManagedUser
    {
        $user = $this->get(BackendUserManager::class)->findManageableByUid($uid, self::MANAGER);
        self::assertNotNull($user);
        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function storedSession(): array
    {
        return $this->get(SessionManager::class)->getSessionBackend('BE')
            ->get($this->actor->getSession()->getIdentifier());
    }
}
