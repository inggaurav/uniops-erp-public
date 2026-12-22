<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Http\Requests\PortalRegisterRequest;
use Modules\UniOpsStudentLifecycle\Services\ApplicantService;

class PortalRegistrationController extends Controller
{
    public function __construct(protected ApplicantService $applicantService) {}

    public function showRegister(Request $request): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('uniops.apply.dashboard');
        }

        $orgName = Organization::first()?->name ?? 'University Admissions';

        return Inertia::render('UniOps/Portal/Register', [
            'orgName' => $orgName,
        ]);
    }

    public function register(PortalRegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // Resolve active organization context
        $org = Organization::firstOrFail();

        // 1. Create User
        $user = User::create([
            'name' => "{$validated['first_name']} {$validated['last_name']}",
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'applicant',
            'type' => 'applicant',
            'phone' => $validated['phone'],
            'is_active' => true,
        ]);

        // 2. Create StudApplicant profile
        $applicant = $this->applicantService->createApplicant(
            organizationId: (int) $org->id,
            firstName: $validated['first_name'],
            lastName: $validated['last_name'],
            dateOfBirth: $validated['date_of_birth'],
            gender: $validated['gender'],
            primaryEmail: $validated['email'],
            primaryPhone: $validated['phone'],
            nationality: $validated['nationality'] ?? 'Indian',
            user: $user,
            metadata: []
        );

        Auth::login($user);

        return redirect()->route('uniops.apply.dashboard')
            ->with('success', 'Registration complete! Welcome to the admissions portal.');
    }

    public function showLogin(Request $request): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('uniops.apply.dashboard');
        }

        $orgName = Organization::first()?->name ?? 'University Admissions';

        return Inertia::render('UniOps/Portal/Login', [
            'orgName' => $orgName,
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->intended(route('uniops.apply.dashboard'));
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('uniops.apply.login');
    }
}
