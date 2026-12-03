<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // A tab left open past the session lifetime posts a stale token. For sign-out that
        // is harmless: the member is already effectively signed out, so send them to sign-in
        // instead of showing "419 Page Expired".
        $this->renderable(function (TokenMismatchException $e, Request $request) {
            if ($request->routeIs('logout') && ! $request->expectsJson()) {
                return redirect()->route('login');
            }

            return null;
        });
    }

    /**
     * Render exceptions as JSON for the workspace API endpoints and AJAX requests.
     *
     * @param  Request  $request
     */
    protected function shouldReturnJson($request, Throwable $e): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }
}
