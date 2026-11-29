<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;

final class AuthController extends Controller
{
    public function __construct(private AuthService $auth)
    {
    }

    public function showLogin(Request $request): Response
    {
        return new Response(View::render('auth/login', ['title' => 'Iniciar sesión'], 'layouts/auth'));
    }

    public function login(Request $request): Response
    {
        $email = (string) $request->input('email', '');
        $password = $request->input('password', '');
        if ($email === '' || !is_string($password) || $password === '' || mb_strlen($email) > 190 || strlen($password) > 200) {
            Session::flash('error', 'Introduzca su correo y contraseña.');
            Session::flash('old', ['email' => mb_substr($email, 0, 190)]);
            return $this->redirect('/login');
        }
        try {
            $ok = $this->auth->attempt($email, $password, $request->ip());
        } catch (\App\Exceptions\BusinessRuleException $e) {
            // Bloqueo temporal: volver siempre al login (sin depender de la cabecera Referer)
            Session::flash('error', $e->getMessage());
            Session::flash('old', ['email' => $email]);
            return $this->redirect('/login');
        }
        if (!$ok) {
            // Mensaje genérico: no revela si el usuario existe o si la cuenta está inactiva.
            Session::flash('error', 'Credenciales no válidas.');
            Session::flash('old', ['email' => $email]);
            return $this->redirect('/login');
        }
        $this->success('Bienvenido de nuevo.');
        return $this->redirect('/');
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();
        Session::reopen();
        Session::flash('success', 'Sesión cerrada correctamente.');
        return $this->redirect('/login');
    }
}
