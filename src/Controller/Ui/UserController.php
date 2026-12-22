<?php

namespace App\Controller\Ui;

use App\Entity\User;
use App\Exception\AccountBalanceBoundaryException;
use App\Exception\TransactionBoundaryException;
use App\Exception\TransactionInvalidException;
use App\Form\CreateTransactionType;
use App\Form\CreateUserType;
use App\Form\EditUserType;
use App\Form\TransferTransactionType;
use App\Repository\ArticleRepository;
use App\Repository\UserRepository;
use App\Service\SettingsService;
use App\Service\TransactionErrorMessage;
use App\Service\TransactionService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class UserController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly SettingsService $settings,
        private readonly EntityManagerInterface $em,
        private readonly TransactionService $transactionService,
        private readonly TransactionErrorMessage $transactionErrors,
        private readonly ArticleRepository $articleRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/user/{id}', name: 'users_detail', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function detail(User $user, Request $request): Response
    {
        $showSend = $this->settings->getOrDefault('payment.transactions.enabled', true) && !$user->isDisabled();
        $showBuy = $this->settings->getOrDefault('article.enabled', true) && !$user->isDisabled();
        $tab = $request->query->getString('tab', $this->settings->getOrDefault('article.autoOpen', false) ? 'buy' : 'cash');
        $cash = [
            'deposit_enabled' => (bool) $this->settings->getOrDefault('payment.deposit.enabled', true),
            'deposit_custom' => (bool) $this->settings->getOrDefault('payment.deposit.custom', true),
            'dispense_enabled' => (bool) $this->settings->getOrDefault('payment.dispense.enabled', true),
            'dispense_custom' => (bool) $this->settings->getOrDefault('payment.dispense.custom', true),
        ];
        $showCash = !$user->isDisabled() && in_array(true, $cash, true);
        $showPaypal = $this->settings->getOrDefault('paypal.enabled', false) && !$user->isDisabled();
        $enabledTabs = ['edit' => true, 'send' => $showSend, 'buy' => $showBuy, 'cash' => $showCash, 'paypal' => $showPaypal];
        if (!($enabledTabs[$tab] ?? false)) {
            $tab = $showCash ? 'cash' : ($showBuy ? 'buy' : null);
        }

        $editForm = null;
        if ('edit' === $tab) {
            $editForm = $this->createForm(EditUserType::class, [
                'name' => $user->getName(),
                'email' => $user->getEmail(),
                'isDisabled' => $user->isDisabled(),
            ])->createView();
        }

        // no limit: a capped picker would make articles beyond the cap unpurchasable
        $buyData = 'buy' === $tab ? [
            'articles' => $this->articleRepository->findBy(['active' => true], ['usageCount' => 'DESC', 'name' => 'ASC']),
        ] : null;

        $recent = $this->transactionService->recentFor($user);
        $session = $request->getSession();
        $flashes = $session instanceof FlashBagAwareSessionInterface ? $session->getFlashBag() : null;
        $receiptId = $flashes?->get('receipt')[0] ?? null;
        $draft = $flashes?->get('transaction_draft')[0] ?? null;

        return $this->render('users/detail.html.twig', [
            'user' => $user,
            'activeTab' => $tab,
            'recentTransactions' => $recent,
            'receipt' => array_find($recent, static fn ($row) => $row['tx']->getId() === $receiptId),
            'draft' => $draft && $draft['user'] === $user->getId() && $draft['tab'] === $tab ? $draft : [],
            'showCashTab' => $showCash,
            'editForm' => $editForm,
            'showSendTab' => $enabledTabs['send'],
            'showBuyTab' => $enabledTabs['buy'],
            'showPaypalTab' => $enabledTabs['paypal'],
            'transferForm' => 'send' === $tab ? $this->createForm(TransferTransactionType::class, null, ['exclude_user' => $user])->createView() : null,
            'cash' => 'cash' === $tab ? $cash + [
                'deposit' => $this->cashSteps($user, 'deposit'),
                'dispense' => $this->cashSteps($user, 'dispense'),
                'custom_form' => $this->createForm(CreateTransactionType::class, null, ['user_id' => $user->getId()])->createView(),
            ] : null,
            'buy' => $buyData,
        ]);
    }

    /**
     * @return array{steps: list<array{amount: int, disabled: bool}>, help: string}
     */
    private function cashSteps(User $user, string $direction): array
    {
        $steps = [];
        $errors = [];
        foreach ((array) $this->settings->getOrDefault("payment.$direction.steps", []) as $cents) {
            $amount = 'deposit' === $direction ? (int) $cents : -(int) $cents;
            $disabled = false;
            try {
                $this->transactionService->checkCashAmount($user, $amount);
            } catch (TransactionBoundaryException|AccountBalanceBoundaryException|TransactionInvalidException $e) {
                $disabled = true;
                $errors[] = $this->transactionErrors->describe($e);
            }
            $steps[] = ['amount' => $amount, 'disabled' => $disabled];
        }

        return ['steps' => $steps, 'help' => implode(' ', array_unique($errors))];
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
