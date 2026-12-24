<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

final class WebPagesController extends BaseController
{
    private const REGISTRATION_TYPES = [
        'school' => 'school',
        'coaching_institute' => 'coaching-institute',
        'training_center' => 'training-center',
    ];

    public function account(): ResponseInterface
    {
        return $this->page('login')->setHeader('Cache-Control', 'no-store');
    }

    public function portal(): ResponseInterface
    {
        return $this->page('portal');
    }

    public function dashboard(): ResponseInterface
    {
        return $this->page('index');
    }

    public function enquiry(): ResponseInterface
    {
        return $this->page('public-enquiry')->setHeader('Cache-Control','no-store')->setHeader('Referrer-Policy','no-referrer');
    }

    public function admissions(): ResponseInterface
    {
        return $this->page('apply');
    }

    public function legacyLogin(): ResponseInterface
    {
        if ($this->request->getGet('mode') === 'register') {
            $type = $this->request->getGet('type');
            $segment = is_string($type) ? self::REGISTRATION_TYPES[$type] ?? null : null;
            return $this->redirectTo('/register' . ($segment ? '/' . $segment : ''));
        }
        return $this->redirectTo($this->workspacePath('/sign-in', $this->request->getGet('workspace')))
            ->setHeader('Cache-Control', 'no-store');
    }

    public function legacyAdmissions(): ResponseInterface
    {
        return $this->redirectTo($this->workspacePath('/admissions', $this->request->getGet('tenant')));
    }

    public function legacyPortal(): ResponseInterface
    {
        return $this->redirectTo('/portal');
    }

    public function legacyDashboard(): ResponseInterface
    {
        return $this->redirectTo('/dashboard');
    }

    private function workspacePath(string $base, mixed $slug): string
    {
        return is_string($slug) && preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', $slug) ? $base . '/' . $slug : $base;
    }

    private function redirectTo(string $path): ResponseInterface
    {
        return redirect()->setStatusCode(301)->setHeader('Location', $path);
    }

    private function page(string $template): ResponseInterface
    {
        return $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')->setContentType('text/html')->setBody(file_get_contents(APPPATH . 'Views/pages/' . $template . '.html'));
    }
}
