<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\LibraryFines;
use App\Services\Money;
use CodeIgniter\RESTful\ResourceController;
use DomainException;

final class LibraryFinesController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $page = filter_var($this->request->getGet('page') ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($page === false) return $this->failValidationErrors(['page' => 'Choose a valid page.']);
        return $this->operation(fn ($service, $identity) => $service->listing($identity, $page));
    }

    public function assess($id)
    {
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['daily_rate' => 'required', 'cap_amount' => 'required',
            'grace_days' => 'required|is_natural|less_than_equal_to[365]', 'currency' => 'required|in_list[' . implode(',', Money::CURRENCIES) . ']'])) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'Enter fine calculation details.']);
        }
        return $this->operation(fn ($service, $identity) => $service->assess($identity, (int) $id, $data));
    }

    public function waive($id)
    {
        $data = $this->request->getJSON(true);
        $reason = is_array($data) && is_string($data['reason'] ?? null) ? trim($data['reason']) : '';
        if ($reason === '' || mb_strlen($reason) > 1000) return $this->failValidationErrors(['reason' => 'Enter a waiver reason of up to 1000 characters.']);
        return $this->operation(fn ($service, $identity) => $service->waive($identity, (int) $id, $reason));
    }

    private function operation(callable $operation)
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        try {
            return $this->respond($operation(new LibraryFines(), (new AuthService())->authenticate($this->request)));
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        }
    }
}
