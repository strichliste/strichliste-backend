<?php

namespace App\Controller\Ui;

use App\Repository\UserRepository;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    private const int PAGE_SIZE = 30;

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly UserService $userService,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        $me = $this->userRepository->find((int) $request->cookies->getString('me'));
        if (!$me || $me->isDisabled()) {
            return $this->redirectToRoute('users_active');
        }

        return $this->redirectToRoute('users_detail', ['id' => $me->getId()]);
    }

    #[Route('/user/active', name: 'users_active', methods: ['GET'])]
    public function activeUsers(Request $request): Response
    {
        $since = $this->userService->getStaleDateTime();

        return $this->renderList(
            fn (int $offset) => $this->userRepository->findAllActivePaginated($since, self::PAGE_SIZE, $offset),
            max(1, $request->query->getInt('page', 1)),
            true,
            trim($request->query->getString('q')),
        );
    }

    #[Route('/user/inactive', name: 'users_inactive', methods: ['GET'])]
    public function inactiveUsers(Request $request): Response
    {
        $since = $this->userService->getStaleDateTime();

        return $this->renderList(
            fn (int $offset) => $this->userRepository->findAllInactivePaginated($since, self::PAGE_SIZE, $offset),
            max(1, $request->query->getInt('page', 1)),
            false,
            trim($request->query->getString('q')),
        );
    }

    /**
     * @param callable(int $offset): array{users: list<\App\Entity\User>, total: int} $fetch
     */
    private function renderList(callable $fetch, int $page, bool $active, string $query): Response
    {
        if ('' !== $query) {
            $fetch = fn (int $offset) => $this->userRepository->searchEnabledPaginated($query, self::PAGE_SIZE, $offset);
        }
        $result = $fetch(($page - 1) * self::PAGE_SIZE);
        $totalPages = max(1, (int) ceil($result['total'] / self::PAGE_SIZE));

        // out-of-range page: re-fetch the real last page instead of rendering an empty list
        if ($page > $totalPages) {
            $page = $totalPages;
            $result = $fetch(($page - 1) * self::PAGE_SIZE);
        }

        return $this->render('users/list.html.twig', [
            'users' => $result['users'],
            'query' => $query,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $result['total'],
            'active' => $active,
        ]);
    }
}
