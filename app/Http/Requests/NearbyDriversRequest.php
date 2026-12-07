<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class NearbyDriversRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxRadius = (int) config('ride.matching.max_radius_meters');

        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['nullable', 'integer', 'min:100', "max:{$maxRadius}"],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('ride.matching.max_per_page')],
        ];
    }
}
