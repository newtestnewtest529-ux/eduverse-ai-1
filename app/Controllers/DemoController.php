<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

final class DemoController extends BaseController
{
    public function show(string $type = 'school', ?string $section = null): string|RedirectResponse
    {
        $types = [
            'school' => ['School', 'Maple Grove School', 'Grade 8 · Section A', 'school'],
            'coaching' => ['Coaching institute', 'Horizon Coaching', 'Exam preparation · Morning batch', 'coaching-institute'],
            'training' => ['Training center', 'Clearwater Training', 'Data skills · Evening cohort', 'training-center'],
        ];
        $views = ['attendance' => 'Attendance', 'learning' => 'Learning', 'fees' => 'Fees', 'access' => 'Family access'];
        if ($section !== null && !isset($views[$section])) throw PageNotFoundException::forPageNotFound();
        $legacy = $this->request->getGet('view');
        if ($legacy !== null) {
            $active = $section ?? (is_string($legacy) && isset($views[$legacy]) ? $legacy : 'attendance');
            return redirect()->setStatusCode(301)->setHeader('Location', '/demo/' . $type . '/' . $active);
        }

        return view('demo', [
            'type' => $type, 'types' => $types, 'views' => $views, 'active' => $section ?? 'attendance',
        ]);
    }
}
