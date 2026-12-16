<?php

namespace App\Http\Requests\Acars;

use App\Rules\Airfield\AirfieldIcao;
use App\Rules\Squawk\SqauwkCode;
use Illuminate\Foundation\Http\FormRequest;

class SendPdcClearance extends FormRequest
{
    public function rules(): array
    {
        return [
            'destination' => ['required', 'string', new AirfieldIcao],
            'runway' => ['required', 'string', 'max:5'],
            'sid' => ['nullable', 'string', 'max:10'],
            'initial_altitude' => ['required', 'string', 'max:10'],
            'squawk' => ['required', new SqauwkCode],
            'frequency' => ['required', 'string', 'regex:/^\d{3}\.\d{1,3}$/'],
            'remarks' => ['nullable', 'string', 'max:100'],
        ];
    }
}
