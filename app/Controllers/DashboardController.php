<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Security\Auth;
use App\Services\DashboardService;

final class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard, private Auth $auth)
    {
    }

    public function index(Request $request): Response
    {
        return $this->view('dashboard/index', [
            'title' => 'Dashboard',
            'charts' => true,
            'data' => $this->dashboard->data((int) $this->auth->id()),
            'user' => $this->auth->user(),
        ]);
    }
}
