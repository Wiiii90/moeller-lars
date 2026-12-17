<?php

namespace App\Http\Controllers;

use App\Domain\Accounts\AdminUserManagement;
use App\Support\AdminPasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AdminInvitationController
{
    public function show(): Response
    {
        return response()->view('filament.pages.accept-admin-invitation');
    }

    public function accept(Request $request, AdminUserManagement $management): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'invitation' => ['required', 'alpha_num:ascii', 'size:64'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', 'string', 'max:'.AdminPasswordPolicy::MAXIMUM_LENGTH],
        ]);

        $management->accept($data['invitation'], $data['name'], $data['password']);

        return $request->expectsJson()
            ? response()->json(['accepted' => true])
            : redirect()->route('filament.admin.auth.login');
    }
}
