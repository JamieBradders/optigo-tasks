<?php

namespace App\Http\Requests;

use App\Mail\EmailDelivery;
use Illuminate\Validation\Validator;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest as FortifyRequest;

/**
 * Takes the place of Fortify's own request, to refuse before a reset link is made when it could not be emailed.
 */
class SendPasswordResetLinkRequest extends FortifyRequest
{
    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! EmailDelivery::isOn()) {
                    $validator->errors()->add('email', __("We can't email you a reset link because email is off. Ask the person who set up OptiGo Tasks to help you get back in."));
                }
            },
        ];
    }
}
