<?php

namespace App\Controller\Ui;

use App\Entity\Article;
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
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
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
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    #[Route('/user/{id}', name: 'users_detail', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function detail(User $user, Request $request): Response
    {
        $tabs = $this->enabledTabs($user);
        $tab = $request->query->getString('tab', $this->settings->getOrDefault('article.autoOpen', false) ? 'buy' : 'cash');
        if (!($tabs[$tab] ?? false)) {
            $tab = $tabs['cash'] ? 'cash' : ($tabs['buy'] ? 'buy' : null);
        }

        $recent = $this->transactionService->recentFor($user);
        $receiptId = $this->takeFlash($request, 'receipt');
        $draft = $this->takeFlash($request, 'transaction_draft');

        return $this->render('users/detail.html.twig', [
            'user' => $user,
            'tabs' => $tabs,
            'activeTab' => $tab,
            'recentTransactions' => $recent,
            'receipt' => array_find($recent, static fn ($row) => $row['tx']->getId() === $receiptId),
            'draft' => $draft && $draft['user'] === $user->getId() && $draft['tab'] === $tab ? $draft : [],
        ] + $this->tabData($user, $tab));
    }

    // remembers the user on this device only; a shortcut, not a login
    #[Route('/user/{id}/me', name: 'users_me', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function me(User $user, Request $request): Response
    {
        $response = $this->redirectToRoute('users_detail', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
        if (!$this->isCsrfTokenValid('me'.$user->getId(), $request->request->getString('_token'))) {
            return $response;
        }

        if ($request->request->getBoolean('me')) {
            $response->headers->setCookie(Cookie::create('me', (string) $user->getId(), '+1 year'));
            $this->addFlash('success', $this->translator->trans('user.me.on'));
        } else {
            $response->headers->clearCookie('me');
            $this->addFlash('success', $this->translator->trans('user.me.off'));
        }

        return $response;
    }

    /**
     * @return array<string, bool> in display order
     */
    private function enabledTabs(User $user): array
    {
        $active = !$user->isDisabled();

        return [
            'cash' => $active && in_array(true, $this->cashSettings(), true),
            'buy' => $active && $this->settings->getOrDefault('article.enabled', true),
            'send' => $active && $this->settings->getOrDefault('payment.transactions.enabled', true),
            'edit' => true,
            'paypal' => $active && $this->settings->getOrDefault('paypal.enabled', false),
        ];
    }

    /**
     * @return array<string, mixed> what the template of the open tab needs
     */
    private function tabData(User $user, ?string $tab): array
    {
        return match ($tab) {
            'cash' => ['cash' => $this->cashSettings() + [
                'deposit' => $this->cashSteps($user, 'deposit'),
                'dispense' => $this->cashSteps($user, 'dispense'),
                'custom_form' => $this->createForm(CreateTransactionType::class, null, ['user_id' => $user->getId()])->createView(),
            ], 'favorites' => $this->favorites($user)],
            // all of them: the template only hides those after perPage, so the search still finds them
            'buy' => ['buy' => [
                'per_page' => max(0, (int) $this->settings->getOrDefault('article.perPage', 20)),
                'articles' => $this->articleRepository->findActiveForUser($user),
            ]],
            'send' => ['transferForm' => $this->createForm(TransferTransactionType::class, null, ['exclude_user' => $user])->createView()],
            'edit' => ['editForm' => $this->createEditForm($user)->createView()],
            default => [],
        };
    }

    /**
     * @return list<Article>
     */
    private function favorites(User $user): array
    {
        $limit = (int) $this->settings->getOrDefault('article.favorites', 3);
        if ($limit < 1 || !$this->settings->getOrDefault('article.enabled', true)) {
            return [];
        }

        return $this->articleRepository->findFavorites($user, $limit);
    }

    /**
     * @return array<string, bool>
     */
    private function cashSettings(): array
    {
        return [
            'deposit_enabled' => (bool) $this->settings->getOrDefault('payment.deposit.enabled', true),
            'deposit_custom' => (bool) $this->settings->getOrDefault('payment.deposit.custom', true),
            'dispense_enabled' => (bool) $this->settings->getOrDefault('payment.dispense.enabled', true),
            'dispense_custom' => (bool) $this->settings->getOrDefault('payment.dispense.custom', true),
        ];
    }

    private function takeFlash(Request $request, string $type): mixed
    {
        $session = $request->getSession();

        return $session instanceof FlashBagAwareSessionInterface ? $session->getFlashBag()->get($type)[0] ?? null : null;
    }

    /**
     * @return FormInterface<array<string, mixed>>
     */
    private function createEditForm(User $user): FormInterface
    {
        return $this->createForm(EditUserType::class, [
            'name' => $user->getName(),
            'email' => $user->getEmail(),
            'isDisabled' => $user->isDisabled(),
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
                    $this->dispatcher->dispatch($user, 'user.created');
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
        $form = $this->createEditForm($user);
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
