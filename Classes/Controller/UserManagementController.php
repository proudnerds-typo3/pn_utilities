<?php

declare(strict_types=1);

namespace Proudnerds\Utilities\Controller;

use Proudnerds\Utilities\Configuration\Feature;
use Proudnerds\Utilities\Domain\ManagedUser;
use Proudnerds\Utilities\Domain\UserInput;
use Proudnerds\Utilities\Service\BackendUserManager;
use Proudnerds\Utilities\Service\BackendUserSwitcher;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use TYPO3\CMS\Backend\Authentication\PasswordReset;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\AllowedMethodsTrait;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

final class UserManagementController extends ActionController
{
    use AllowedMethodsTrait;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly BackendUserManager $userManager,
        private readonly PasswordReset $passwordReset,
        private readonly PageRenderer $pageRenderer,
        private readonly Context $context,
        private readonly BackendUserSwitcher $userSwitcher,
        private readonly UriBuilder $backendUriBuilder,
        private readonly LoggerInterface $logger,
    ) {}

    public function listAction(): ResponseInterface
    {
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/modal.js');
        $moduleTemplate = $this->createModuleTemplate();
        $moduleTemplate->assignMultiple([
            'users' => $this->userManager->findManageable($this->managerUid()),
            'groups' => $this->userManager->getAssignableGroups(),
            'passwordResetEnabled' => $this->isPasswordResetEnabled(),
            'switchUserEnabled' => $this->isSwitchUserAllowed(),
        ]);
        return $moduleTemplate->renderResponse('UserManagement/List');
    }

    public function newAction(): ResponseInterface
    {
        return $this->renderForm(new UserInput('', '', '', []), null, []);
    }

    protected function initializeCreateAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
    }

    public function createAction(): ResponseInterface
    {
        $input = $this->readInput();
        $errors = $this->userManager->validate($input);
        if ($errors !== []) {
            return $this->renderForm($input, null, $errors);
        }

        $language = (string)($this->getBackendUser()->user['lang'] ?? '') ?: 'en';
        $uid = $this->userManager->create($input, $language, $this->getBackendUser());
        $this->addMessage('created', [$input->username]);
        $this->sendPasswordReset($uid, $input->email);
        return $this->redirect('list');
    }

    public function editAction(int $uid): ResponseInterface
    {
        $user = $this->findUserOrNull($uid);
        if ($user === null) {
            return $this->notFound();
        }
        return $this->renderForm(UserInput::fromUser($user), $user, []);
    }

    protected function initializeUpdateAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
    }

    public function updateAction(int $uid): ResponseInterface
    {
        $user = $this->findUserOrNull($uid);
        if ($user === null) {
            return $this->notFound();
        }
        $input = $this->readInput();
        $errors = $this->userManager->validate($input, $user);
        if ($errors !== []) {
            return $this->renderForm($input, $user, $errors);
        }

        $this->userManager->update($user, $input, $this->getBackendUser());
        $this->addMessage('updated', [$user->username]);
        return $this->redirect('list');
    }

    protected function initializeDisableAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
    }

    public function disableAction(int $uid): ResponseInterface
    {
        return $this->toggle($uid, true);
    }

    protected function initializeEnableAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
    }

    public function enableAction(int $uid): ResponseInterface
    {
        return $this->toggle($uid, false);
    }

    protected function initializeDeleteAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
    }

    public function deleteAction(int $uid): ResponseInterface
    {
        $user = $this->findUserOrNull($uid);
        if ($user === null) {
            return $this->notFound();
        }
        $this->userManager->delete($user, $this->getBackendUser());
        $this->addMessage('deleted', [$user->username]);
        return $this->redirect('list');
    }

    protected function initializeSendPasswordResetAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
    }

    public function sendPasswordResetAction(int $uid): ResponseInterface
    {
        $user = $this->findUserOrNull($uid);
        if ($user === null) {
            return $this->notFound();
        }
        $this->sendPasswordReset($user->uid, $user->email);
        return $this->redirect('list');
    }

    protected function initializeDeactivateMfaAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
    }

    /**
     * Switches off the MFA of a user who lost their authenticator, so they can log in with their password
     * alone and set up MFA again.
     */
    public function deactivateMfaAction(int $uid): ResponseInterface
    {
        $user = $this->findUserOrNull($uid);
        if ($user === null) {
            return $this->notFound();
        }
        if ($this->userManager->deactivateMfa($user, $this->request, $this->getBackendUser())) {
            $this->addMessage('mfaDeactivated', [$user->username]);
        } else {
            $this->addMessage('mfaNotDeactivated', [$user->username], ContextualFeedbackSeverity::ERROR);
        }
        return $this->redirect('list');
    }

    protected function initializeSwitchUserAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
    }

    /**
     * Logs the manager in as the chosen user, then renders a page whose script reloads the whole backend
     * as that user, on the dashboard: the user usually has no access to this module. A redirect would only
     * reload the module frame, and the core turns a top-window request to a module into a GET, so neither
     * works. Also makes this module the manager's start page for when they exit the switch.
     */
    public function switchUserAction(int $uid): ResponseInterface
    {
        $user = $this->findUserOrNull($uid);
        if ($user === null || !$this->isSwitchUserAllowed()) {
            return $this->notFound();
        }
        if (!$this->userSwitcher->switchTo($user, $this->getBackendUser())) {
            $this->addMessage('switchFailed', [$user->username], ContextualFeedbackSeverity::ERROR);
            return $this->redirect('list');
        }
        // Still the manager's own record in this request: after "Exit switch user" they return to this module.
        $manager = $this->getBackendUser();
        $manager->uc['startModuleOnFirstLogin'] = 'pn_user_management';
        $manager->writeUC();

        $this->pageRenderer->loadJavaScriptModule('@proudnerds/pn-utilities/reload-backend.js');
        $moduleTemplate = $this->createModuleTemplate();
        $moduleTemplate->assignMultiple([
            'user' => $user,
            'reloadUrl' => (string)$this->backendUriBuilder->buildUriFromRoute('main', ['redirect' => 'dashboard']),
        ]);
        return $moduleTemplate->renderResponse('UserManagement/Switched');
    }

    /**
     * Switching is off unless an admin enabled it, and never offered to someone who already works as
     * another user.
     */
    private function isSwitchUserAllowed(): bool
    {
        return Feature::SwitchUser->isEnabled() && $this->getBackendUser()->getOriginalUserIdWhenInSwitchUserMode() === null;
    }

    /**
     * @param array<string, string> $errors
     */
    private function renderForm(UserInput $input, ?ManagedUser $user, array $errors): ResponseInterface
    {
        $groupOptions = [];
        foreach ($this->userManager->getAssignableGroups() as $uid => $title) {
            $groupOptions[] = ['uid' => $uid, 'title' => $title, 'selected' => in_array($uid, $input->groupUids, true)];
        }

        $moduleTemplate = $this->createModuleTemplate();
        $moduleTemplate->assignMultiple([
            'input' => $input,
            'user' => $user,
            'formArguments' => $user !== null ? ['uid' => $user->uid] : [],
            'errors' => $errors,
            'groupOptions' => $groupOptions,
        ]);
        return $moduleTemplate->renderResponse('UserManagement/Form');
    }

    private function toggle(int $uid, bool $disable): ResponseInterface
    {
        $user = $this->findUserOrNull($uid);
        if ($user === null) {
            return $this->notFound();
        }
        $this->userManager->setDisabled($user, $disable, $this->getBackendUser());
        $this->addMessage($disable ? 'disabled' : 'enabled', [$user->username]);
        return $this->redirect('list');
    }

    /**
     * The core only sends the mail to enabled users with a unique address, and silently drops requests
     * beyond its rate limit, so the message says the mail was requested, not that it arrived. When the
     * mail transport fails, the error is logged and shown as a message: the user record already exists,
     * so an error page would hide that the account was created.
     */
    private function sendPasswordReset(int $uid, string $email): void
    {
        if (!$this->isPasswordResetEnabled() || !$this->passwordReset->isEnabledForUser($uid)) {
            $this->addMessage('resetUnavailable', [$email], ContextualFeedbackSeverity::WARNING);
            return;
        }
        try {
            $this->passwordReset->initiateReset($this->request, $this->context, $email);
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Password reset mail for backend user {uid} could not be sent: {message}', [
                'uid' => $uid,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
            $this->addMessage('resetFailed', [$email], ContextualFeedbackSeverity::ERROR);
            return;
        }
        $this->addMessage('resetSent', [$email]);
    }

    private function isPasswordResetEnabled(): bool
    {
        return (bool)($GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] ?? false);
    }

    private function findUserOrNull(int $uid): ?ManagedUser
    {
        return $this->userManager->findManageableByUid($uid, $this->managerUid());
    }

    private function notFound(): ResponseInterface
    {
        $this->addMessage('notFound', [], ContextualFeedbackSeverity::ERROR);
        return $this->redirect('list');
    }

    private function readInput(): UserInput
    {
        $data = $this->request->hasArgument('user') ? $this->request->getArgument('user') : [];
        return UserInput::fromArray(is_array($data) ? $data : []);
    }

    private function createModuleTemplate(): ModuleTemplate
    {
        $moduleTemplate = $this->moduleTemplateFactory->create($this->request);
        $moduleTemplate->setFlashMessageQueue($this->getFlashMessageQueue());
        $moduleTemplate->setTitle($this->translate('users.title'));
        return $moduleTemplate;
    }

    /**
     * @param list<string> $arguments
     */
    private function addMessage(string $key, array $arguments, ContextualFeedbackSeverity $severity = ContextualFeedbackSeverity::OK): void
    {
        $this->addFlashMessage($this->translate('users.message.' . $key, $arguments), '', $severity);
    }

    /**
     * @param list<string> $arguments
     */
    private function translate(string $key, array $arguments = []): string
    {
        return LocalizationUtility::translate(
            'LLL:EXT:pn_utilities/Resources/Private/Language/locallang.xlf:' . $key,
            null,
            $arguments,
        ) ?? $key;
    }

    private function managerUid(): int
    {
        return (int)$this->getBackendUser()->getUserId();
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
