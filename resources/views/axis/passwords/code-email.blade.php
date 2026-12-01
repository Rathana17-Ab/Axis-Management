<x-mail::message>
# Your verification code

Use this 6-digit code to reset your Axis Management password:

<x-mail::panel>
## {{ $code }}
</x-mail::panel>

This code expires in {{ $expireMinutes }} minutes.

If you did not request a password reset, no further action is required.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
