<?php

declare(strict_types=1);

namespace Proudnerds\Utilities\Service;

use Proudnerds\Utilities\Domain\ManagedUser;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Authentication\Event\SwitchUserEvent;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Session\SessionManager;
use TYPO3\CMS\Core\SysLog\Type;

/**
 * Lets a user manager work as one of their managed users, the way the core lets admins switch user.
 * The core refuses non-admins, so this repeats its session swap: the session keeps the manager's uid
 * in "backuserid", which makes the core show "Exit switch user" and record the manager as the
 * impersonator in every log entry written meanwhile.
 */
final class BackendUserSwitcher
{
    /**
     * Same action number as the core's own switch user log entry, so the Log module lists both alike.
     */
    private const LOG_ACTION_SWITCH_USER = 2;

    public function __construct(
        private readonly SessionManager $sessionManager,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * Turns the actor's session into a session of the target user, and logs it. Returns false without
     * changing anything when the actor already works as someone else (no chains of switches) or when the
     * target cannot log in now: disabled, or outside its start and end time. The caller must have checked
     * that the actor may manage the target, and must reload the whole backend afterwards.
     */
    public function switchTo(ManagedUser $target, BackendUserAuthentication $actor): bool
    {
        if ($actor->getOriginalUserIdWhenInSwitchUserMode() !== null || $target->uid === $actor->getUserId()) {
            return false;
        }
        $targetRecord = BackendUtility::getRecord('be_users', $target->uid, '*', BackendUtility::BEenableFields('be_users'));
        if ($targetRecord === null || (int)$targetRecord['admin'] !== 0) {
            return false;
        }

        $actor->writelog(Type::LOGIN, self::LOG_ACTION_SWITCH_USER, 0, null, 'User %s switched to user %s (be_users:%s)', [
            $actor->getUserName() ?? '',
            $targetRecord['username'] ?? '',
            $target->uid,
        ]);

        $session = $actor->getSession();
        $session->set('backuserid', $actor->getUserId() ?? 0);
        $sessionRecord = $session->toArray();
        $sessionRecord['ses_userid'] = $target->uid;
        $this->sessionManager->getSessionBackend('BE')->update($session->getIdentifier(), $sessionRecord);
        $actor->enforceNewSessionId();

        $this->eventDispatcher->dispatch(new SwitchUserEvent(
            $actor->getSession()->getIdentifier(),
            $targetRecord,
            (array)$actor->user,
        ));
        return true;
    }
}
