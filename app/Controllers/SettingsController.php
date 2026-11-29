<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AI\AgentRegistry;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AgentRepository;
use App\Repositories\UserRepository;
use App\Security\Auth;
use App\Services\AuditLogService;
use App\Services\AuthService;
use App\Services\RiskMatrixService;
use App\Services\SettingsService;
use App\Services\UserService;

final class SettingsController extends Controller
{
    public function __construct(
        private Auth $auth,
        private AuthService $authService,
        private SettingsService $settings,
        private RiskMatrixService $matrix,
        private AgentRegistry $registry,
        private AgentRepository $agents,
        private UserRepository $users,
        private UserService $userService,
        private AuditLogService $log
    ) {
    }

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), ['profile', 'platform', 'methodology', 'agents', 'users'], true) ? $request->query('tab') : 'profile';
        return $this->view('settings/index', [
            'title' => 'Configuración',
            'breadcrumbs' => [['Configuración', null]],
            'tab' => $tab,
            'user' => $this->auth->user(),
            'permissions' => $this->auth->permissions(),
            'settings' => $this->settings->all(),
            'levels' => $this->matrix->levels(),
            'probability' => $this->matrix->probabilityScale(),
            'impact' => $this->matrix->impactScale(),
            'agents' => $this->agents->all(),
            'agentObjects' => $this->registry->all(),
            'users' => can('users.manage') ? $this->users->all() : [],
            'roles' => $this->users->roles(),
            'ai' => [
                'provider' => Config::get('ai.provider'), 'model' => Config::get('ai.model'),
                'redact' => Config::get('ai.redact_pii'), 'send_content' => Config::get('ai.send_evidence_content'),
                'rate' => Config::get('ai.rate_limit_per_10min'), 'timeout' => Config::get('ai.timeout'),
                'key_configured' => Config::get('ai.api_key') !== '',
                'rag' => \App\Core\Container::getInstance()->get(\App\AI\Retrieval\RetrieverInterface::class)->strategy(),
            ],
            'ocr' => \App\Core\Container::getInstance()->get(\App\Services\Ocr\OcrProviderInterface::class),
        ]);
    }

    public function password(Request $request): Response
    {
        $this->authService->changePassword(
            (int) $this->auth->id(),
            (string) $request->input('current_password', ''),
            (string) $request->input('new_password', ''),
            (string) $request->input('new_password_confirmation', '')
        );
        $this->success('Contraseña actualizada.');
        return $this->redirect('/settings');
    }

    public function platform(Request $request): Response
    {
        $input = $request->all();
        $input['demo_banner'] = $request->input('demo_banner') ? '1' : '0';
        $this->settings->update($input);
        $this->success('Configuración de la plataforma guardada.');
        return $this->redirect('/settings', ['tab' => 'platform']);
    }

    public function riskLevels(Request $request): Response
    {
        $input = $request->input('levels');
        if (!is_array($input)) {
            throw new ValidationException(['levels' => 'Datos de la matriz no válidos.']);
        }
        $known = array_column($this->matrix->levels(), null, 'id');
        $levels = [];
        foreach ($input as $id => $row) {
            if (!isset($known[(int) $id]) || !is_array($row)) {
                throw new ValidationException(['levels' => 'Nivel desconocido.']);
            }
            $levels[] = [
                'id' => (int) $id,
                'label' => trim((string) ($row['label'] ?? '')),
                'min_score' => (int) ($row['min_score'] ?? 0),
                'max_score' => (int) ($row['max_score'] ?? 0),
                'color' => trim((string) ($row['color'] ?? '')),
                'description' => mb_substr(trim((string) ($row['description'] ?? '')), 0, 255) ?: null,
            ];
        }
        $this->matrix->updateLevels($levels);
        $this->success('Metodología de riesgo actualizada. Los nuevos riesgos y reevaluaciones usarán estas bandas.');
        return $this->redirect('/settings', ['tab' => 'methodology']);
    }

    public function toggleAgent(Request $request, int $id): Response
    {
        $agent = $this->agents->find($id);
        if (!$agent) {
            throw new NotFoundException();
        }
        $new = $agent['status'] === 'active' ? 'inactive' : 'active';
        $this->agents->setStatus($id, $new);
        $this->log->log('settings.agent_toggled', 'agent', $id, null, ['agente' => $agent['slug'], 'estado_anterior' => $agent['status'], 'estado_nuevo' => $new]);
        $this->success('Agente ' . ($new === 'active' ? 'activado' : 'desactivado') . '.');
        return $this->redirect('/settings', ['tab' => 'agents']);
    }

    public function storeUser(Request $request): Response
    {
        $this->userService->create($request->all());
        $this->success('Usuario creado.');
        return $this->redirect('/settings', ['tab' => 'users']);
    }

    public function userStatus(Request $request, int $id): Response
    {
        $this->userService->setStatus($id, (string) $request->input('status'));
        $this->success('Estado del usuario actualizado.');
        return $this->redirect('/settings', ['tab' => 'users']);
    }
}
