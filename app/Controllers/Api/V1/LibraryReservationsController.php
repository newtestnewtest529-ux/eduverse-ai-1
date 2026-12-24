<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\LibraryReservations;
use CodeIgniter\RESTful\ResourceController;
use DomainException;

final class LibraryReservationsController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $page = filter_var($this->request->getGet('page') ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($page === false) return $this->failValidationErrors(['page' => 'Choose a valid page.']);
        return $this->operation(fn ($service, $identity) => $service->listing($identity, $page));
    }

    public function create()
    {
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['book_id' => 'required|is_natural_no_zero', 'student_number' => 'permit_empty|max_length[60]'])) return $this->failValidationErrors(['book_id' => 'Choose a book and learner.']);
        return $this->operation(function ($service, $identity) use ($data) {
            $number = is_string($data['student_number'] ?? null) ? trim($data['student_number']) : null;
            if (LibraryReservations::manager($identity) && ($number === null || $number === '')) return $this->failValidationErrors(['student_number' => 'Enter a learner number.']);
            return $service->place($identity, (int) $data['book_id'], $number);
        });
    }

    public function delete($id = null)
    {
        return $this->operation(fn ($service, $identity) => $service->cancel($identity, (int) $id));
    }

    private function operation(callable $operation)
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        try {
            $result = $operation(new LibraryReservations(), (new AuthService())->authenticate($this->request));
            return $result instanceof \CodeIgniter\HTTP\ResponseInterface ? $result : $this->respond($result);
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        }
    }
}
