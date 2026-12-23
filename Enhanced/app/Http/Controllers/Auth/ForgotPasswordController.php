<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Security\AuditLog;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\Request;

class ForgotPasswordController extends Controller
{
    use SendsPasswordResetEmails;

    // The framework says "we can't find a user with that email address". We always give the same answer,
    // so nobody can use this form to find out who has an account.
    protected function sendResetLinkResponse(Request $request, $response)
    {
        AuditLog::record('password.reset_asked', ['result' => $response]);
        return back()->with('status', 'If this email has an account, a reset link was sent to it.');
    }

    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return $this->sendResetLinkResponse($request, $response);
    }
}
