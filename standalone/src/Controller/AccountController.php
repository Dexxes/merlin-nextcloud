<?php

declare(strict_types=1);

namespace Merlin\Standalone\Controller;

use Merlin\Core\Port\ThrottledException;
use Merlin\Core\Port\Throttler;
use Merlin\Standalone\Account\UserDataCleaner;
use Merlin\Standalone\Auth\ApiTokenService;
use Merlin\Standalone\Auth\PasswordHasher;
use Merlin\Standalone\Auth\SessionService;
use Merlin\Standalone\Db\ApiTokenRepository;
use Merlin\Standalone\Db\PasswordResetRepository;
use Merlin\Standalone\Db\UserRepository;
use Merlin\Standalone\Http\Request;
use Merlin\Standalone\Http\Response;

final class AccountController {
    public function __construct(
        private readonly ApiTokenRepository $tokens,
        private readonly ApiTokenService $tokenService,
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly SessionService $sessions,
        private readonly PasswordResetRepository $resetTokens,
        private readonly UserDataCleaner $userData,
        private readonly Throttler $throttler,
    ) {
    }

    /**
     * Passwort ändern. Alle anderen Browser-Sitzungen enden
     * (users.session_version), diese bleibt angemeldet; die Tokens der Apps
     * nur auf Wunsch (revokeTokens). Offene Reset-Links verfallen.
     */
    public function changePassword(Request $request): Response {
        $newPassword = (string) $request->input('newPassword', '');
        if (strlen($newPassword) < 8) {
            return Response::json(['error' => 'password too short'], 400);
        }
        $user = $this->confirmedUser($request, 'currentPassword');
        if ($user instanceof Response) {
            return $user;
        }
        $userId = (int) $user['id'];
        $this->users->updatePassword($userId, $this->hasher->hash($newPassword));
        $this->resetTokens->deleteForUser($userId);
        if (filter_var($request->input('revokeTokens', '0'), FILTER_VALIDATE_BOOLEAN)) {
            $this->tokens->revokeAllForUser($userId);
        }
        $this->sessions->login($userId);
        return Response::noContent();
    }

    /** Eigenes Konto samt allen Daten löschen. */
    public function deleteAccount(Request $request): Response {
        $user = $this->confirmedUser($request, 'password');
        if ($user instanceof Response) {
            return $user;
        }
        if ($this->users->isLastActiveAdmin($user)) {
            return Response::json(['error' => 'last admin'], 409);
        }
        $this->userData->deleteAllFor((string) $user['id']);
        $this->users->delete((int) $user['id']);
        $this->sessions->logout();
        return Response::noContent();
    }

    /**
     * Konto der Anfrage, nur aus der Browser-Sitzung (ein App-Token darf weder
     * das Passwort ändern noch das Konto löschen) und nur mit dem richtigen
     * Passwort, mit derselben Bremse wie die Anmeldung.
     *
     * @return array<string, mixed>|Response users-Zeile oder Ablehnung
     */
    private function confirmedUser(Request $request, string $field): array|Response {
        if ($request->authMethod() !== 'session') {
            return Response::json(['error' => 'browser session required'], 403);
        }
        $user = $this->users->findById($request->authUserId());
        if ($user === null) {
            return Response::json(['error' => 'Not found'], 404);
        }
        $address = $request->remoteAddress();
        try {
            $this->throttler->sleepDelay(PageController::THROTTLE_LOGIN, $address);
        } catch (ThrottledException) {
            return Response::json(['error' => 'Too many requests'], 429);
        }
        if (!$this->hasher->verify((string) $request->input($field, ''), $user['password_hash'])) {
            $this->throttler->registerFailure(PageController::THROTTLE_LOGIN, $address);
            // Nicht 401: die Weboberfläche hielte das für eine abgelaufene Sitzung.
            return Response::json(['error' => 'wrong password'], 403);
        }
        $this->throttler->reset(PageController::THROTTLE_LOGIN, $address);
        return $user;
    }

    public function listTokens(Request $request): Response {
        $tokens = $this->tokens->findByUser($request->authUserId());
        return Response::json(array_map(ApiTokenRepository::toPublicArray(...), $tokens));
    }

    public function createToken(Request $request): Response {
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            return Response::json(['error' => 'name is required'], 400);
        }

        $result = $this->tokenService->create($request->authUserId(), $name);
        return Response::json([
            ...ApiTokenRepository::toPublicArray($result['token']),
            'plainText' => $result['plainText'],
        ], 201);
    }

    public function revokeToken(Request $request): Response {
        $id = (int) $request->routeParam('id');
        $revoked = $this->tokens->revoke($id, $request->authUserId());
        return $revoked ? Response::noContent() : Response::json(['error' => 'Not found'], 404);
    }
}
