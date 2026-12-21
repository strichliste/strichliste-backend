<?php

namespace App\Controller\Ui;

use App\Entity\User;
use App\Form\CreateTransactionType;
use App\Form\CreateUserType;
use App\Form\EditUserType;
use App\Form\TransferTransactionType;
use App\Repository\ArticleRepository;
use App\Repository\TransactionRepository;
use App\Repository\UserRepository;
use App\Service\SettingsService;
use App\Service\TransactionService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class UserController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly TransactionRepository $transactionRepository,
        private readonly SettingsService $settings,
        private readonly EntityManagerInterface $em,
        private readonly TransactionService $transactionService,
        private readonly ArticleRepository $articleRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/user/{id}', name: 'users_detail', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function detail(User $user, Request $request): Response
    {
        $enabledTabs = [
            'edit' => true,
            'send' => $this->settings->getOrDefault('payment.transactions.enabled', true) && !$user->isDisabled(),
            'buy' => $this->settings->getOrDefault('article.enabled', true) && !$user->isDisabled(),
            'paypal' => $this->settings->getOrDefault('paypal.enabled', false) && !$user->isDisabled(),
        ];

        // no tab by default; article.autoOpen forces the buy tab only when no ?tab= is present at all
        $tab = $request->query->getString('tab');
        if (!($enabledTabs[$tab] ?? false)) {
            $tab = null;
        }
        if (null === $tab && !$request->query->has('tab') && $enabledTabs['buy']
            && $this->settings->getOrDefault('article.autoOpen', false)) {
            $tab = 'buy';
        }

        $recent = $this->transactionRepository->findByUser($user, 5, 0);

        $editForm = null;
        if ('edit' === $tab) {
            $editForm = $this->createForm(EditUserType::class, [
                'name' => $user->getName(),
                'email' => $user->getEmail(),
                'isDisabled' => $user->isDisabled(),
            ])->createView();
        }

        $sendData = $this->prepareSendTab($user, 'send' === $tab);
        // no limit: a capped picker would make articles beyond the cap unpurchasable
        $buyData = 'buy' === $tab ? [
            'articles' => $this->articleRepository->findBy(['active' => true], ['usageCount' => 'DESC', 'name' => 'ASC']),
        ] : null;

        $recentMeta = array_map(fn ($tx) => [
            'tx' => $tx,
            'deletable' => $this->transactionService->isDeletable($tx),
        ], $recent);

        return $this->render('users/detail.html.twig', [
            'user' => $user,
            'activeTab' => $tab,
            'recentTransactions' => $recentMeta,
            'editForm' => $editForm,
            'showSendTab' => $enabledTabs['send'],
            'showBuyTab' => $enabledTabs['buy'],
            'showPaypalTab' => $enabledTabs['paypal'],
            'send' => $sendData,
            'buy' => $buyData,
        ]);
    }

    /**
     * @param bool $includeTransferForm true only when the send tab is active — skips an EntityType SELECT otherwise
     *
     * @return array<string, mixed>|null
     */
    private function prepareSendTab(User $user, bool $includeTransferForm = false): ?array
    {
        // payment.transactions.enabled gates only the send tab, not deposit/dispense
        if ($user->isDisabled()) {
            return null;
        }

        $transferForm = $includeTransferForm
            ? $this->createForm(TransferTransactionType::class, null, ['exclude_user' => $user])->createView()
            : null;

        $accountLower = (int) $this->settings->getOrDefault('account.boundary.lower', PHP_INT_MIN);
        $accountUpper = (int) $this->settings->getOrDefault('account.boundary.upper', PHP_INT_MAX);
        $paymentLower = (int) $this->settings->getOrDefault('payment.boundary.lower', PHP_INT_MIN);
        $paymentUpper = (int) $this->settings->getOrDefault('payment.boundary.upper', PHP_INT_MAX);
        $balance = (int) $user->getBalance();

        $stepDisabled = function (int $signedAmount) use ($balance, $accountLower, $accountUpper, $paymentLower, $paymentUpper): bool {
            if ($signedAmount > $paymentUpper || $signedAmount < $paymentLower) {
                return true;
            }
            $resulting = $balance + $signedAmount;

            return $resulting > $accountUpper || $resulting < $accountLower;
        };

        $depositSteps = array_map(
            fn (int $cents) => ['amount' => $cents, 'disabled' => $stepDisabled($cents)],
            (array) $this->settings->getOrDefault('payment.deposit.steps', [])
        );
        $dispenseSteps = array_map(
            fn (int $cents) => ['amount' => -$cents, 'disabled' => $stepDisabled(-$cents)],
            (array) $this->settings->getOrDefault('payment.dispense.steps', [])
        );

        return [
            'deposit_enabled' => (bool) $this->settings->getOrDefault('payment.deposit.enabled', true),
            'deposit_custom' => (bool) $this->settings->getOrDefault('payment.deposit.custom', true),
            'deposit_steps' => $depositSteps,
            'dispense_enabled' => (bool) $this->settings->getOrDefault('payment.dispense.enabled', true),
            'dispense_custom' => (bool) $this->settings->getOrDefault('payment.dispense.custom', true),
            'dispense_steps' => $dispenseSteps,
            // one composer for both directions; the clicked submit button supplies direction
            'custom_form' => $this->createForm(CreateTransactionType::class, null, ['user_id' => $user->getId()])->createView(),
            'transfer_form' => $transferForm,
        ];
    }

    #[Route('/user/active/add', name: 'users_create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $form = $this->createForm(CreateUserType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $name = User::sanitizeName($data['name']);

            $existing = $this->userRepository->findByName($name);
            if ($existing) {
                $form->get('name')->addError(new FormError($this->translator->trans('user.create.errors.duplicate')));
            } else {
                $user = new User()->setName($name);
                $this->em->persist($user);
                try {
                    $this->em->flush();
                    $this->addFlash('success', $this->translator->trans('user.create.success', ['%name%' => $user->getName()]));

                    return $this->redirectToRoute('users_detail', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
                } catch (UniqueConstraintViolationException) {
                    // concurrent create won the race between findByName() and flush()
                    $form->get('name')->addError(new FormError($this->translator->trans('user.create.errors.duplicate')));
                }
            }
        }

        // render() answers 422 itself when handed a submitted invalid form — Turbo needs that
        return $this->render('users/create.html.twig', ['form' => $form]);
    }

    #[Route('/user/{id}/edit', name: 'users_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(User $user, Request $request): Response
    {
        $form = $this->createForm(EditUserType::class, [
            'name' => $user->getName(),
            'email' => $user->getEmail(),
            'isDisabled' => $user->isDisabled(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $name = User::sanitizeName($data['name']);

            $existing = $this->userRepository->findByName($name);
            if ($existing && $existing->getId() !== $user->getId()) {
                $form->get('name')->addError(new FormError($this->translator->trans('user.create.errors.duplicate')));
            } else {
                $user->setName($name);
                $user->setEmail($data['email'] ? trim((string) $data['email']) : null);
                $wasDisabled = $user->isDisabled();
                $user->setDisabled((bool) $data['isDisabled']);
                $this->em->persist($user);
                try {
                    $this->em->flush();

                    if (!$wasDisabled && $user->isDisabled()) {
                        $this->addFlash('success', $this->translator->trans('user.edit.disabled_success', ['%name%' => $user->getName()]));

                        return $this->redirectToRoute('users_active', [], Response::HTTP_SEE_OTHER);
                    }

                    $this->addFlash('success', $this->translator->trans('user.edit.success'));

                    return $this->redirectToRoute('users_detail', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
                } catch (UniqueConstraintViolationException) {
                    // Name was taken between the findByName() check and flush().
                    $form->get('name')->addError(new FormError($this->translator->trans('user.create.errors.duplicate')));
                }
            }
        }

        return $this->render('users/edit.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }
}
