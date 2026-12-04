<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Services\Business\EmployeeInviter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Public landing for the mailed invitation link. Unknown or used tokens 404; expired ones explain. */
class AcceptInvitationController extends Controller
{
    public function __construct(private EmployeeInviter $inviter) {}

    public function show(string $token): Response
    {
        $employee = $this->inviter->find($token) ?? abort(404);

        return Inertia::render('Auth/AcceptInvitation', [
            'token' => $token,
            'business' => Business::whereKey($employee->business_id)->value('name'),
            'email' => $employee->email,
            'role' => $employee->role->label(),
            'expired' => EmployeeInviter::isExpired($employee),
            'hasAccount' => User::where('email', $employee->email)->exists(),
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $employee = $this->inviter->find($token) ?? abort(404);
        abort_if(EmployeeInviter::isExpired($employee), 410, __('This invitation has expired. Ask the owner to send a new one.'));

        $hasAccount = User::where('email', $employee->email)->exists();
        $data = $request->validate([
            'name' => [$hasAccount ? 'nullable' : 'required', 'string', 'max:120'],
            'password' => $hasAccount ? ['required', 'string'] : ['required', 'confirmed', Password::defaults()],
        ]);

        $this->inviter->accept($employee, $data['name'] ?? '', $data['password']);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', __('Welcome to the team!'));
    }
}
