<?php

namespace App\Http\Requests;

use App\Rules\StratumUrl;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMinerPoolRequest extends FormRequest
{
    /** Separate error bag so the miners page can show the error under the right row. */
    protected $errorBag = 'pool';

    /**
     * Ownership check. Runs BEFORE validation, and a failure returns 403.
     * The miner comes from route model binding, so a missing id is already a 404.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('miner'));
    }

    public function attributes(): array
    {
        return ['pool_url' => 'pool URL', 'ip_address' => 'IP address'];
    }

    public function rules(): array
    {
        // Only pool_url is accepted. Anything else in the body (user_id, worker_name...) is ignored.
        return [
            'pool_url' => ['required', 'string', new StratumUrl],
        ];
    }
}
