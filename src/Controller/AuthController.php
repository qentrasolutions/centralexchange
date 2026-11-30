<?php

declare(strict_types=1);

namespace CentralExchange\Controller;

use CentralExchange\Auth\AuthService;
use CentralExchange\Auth\LoginResult;
use CentralExchange\Http\Csrf;
use CentralExchange\Http\Request;
use CentralExchange\Http\Response;
use CentralExchange\View\View;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
        private readonly View $view,
    ) {
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->user() !== null) {
            return Response::redirect('/');
        }

        return new Response($this->view->render('login', ['error' => null, 'login' => '']));
    }

    public function login(Request $request): Response
    {
        if (!$this->csrf->isValid($request->input('_csrf'))) {
            return new Response($this->view->render('login', [
                'error' => 'Die Sitzung ist abgelaufen. Bitte erneut anmelden.',
                'login' => $request->input('login'),
            ]), 400);
        }

        $result = $this->auth->attempt($request->input('login'), $request->input('password'), $request->clientIp());
        if ($result === LoginResult::Success) {
            $this->csrf->rotate();

            return Response::redirect('/');
        }

        return new Response($this->view->render('login', [
            'error' => $result->message(),
            'login' => $request->input('login'),
        ]), $result === LoginResult::Locked ? 429 : 401);
    }

    public function logout(Request $request): Response
    {
        if ($this->csrf->isValid($request->input('_csrf'))) {
            $this->auth->logout($request->clientIp());
        }

        return Response::redirect('/login');
    }
}
