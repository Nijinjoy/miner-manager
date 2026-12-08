<?php

namespace App\Http\Requests;

use App\Rules\StratumUrl;
use Illuminate\Foundation\Http\FormRequest;

class StoreMinerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function attributes(): array
    {
        return ['pool_url' => 'pool URL', 'ip_address' => 'IP address'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'ip_address' => ['required', 'ip'],
            'pool_url' => ['required', 'string', new StratumUrl],
            'worker_name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-]+$/'],
        ];
    }
}
