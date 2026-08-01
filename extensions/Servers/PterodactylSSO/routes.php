<?php

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'can:view,service'])->group(function () {
    Route::get('/services/{service}/pterodactyl/metrics', function (Service $service) {
        if (!$service->product?->server || $service->product->server->extension !== 'PterodactylSSO') {
            abort(404);
        }

        try {
            $metrics = ExtensionHelper::callService($service, 'getLiveMetrics');
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'message' => 'Unable to refresh metrics at this time.',
            ], 422);
        }

        return response()->json($metrics);
    })->name('services.pterodactyl.metrics');

    Route::post('/services/{service}/pterodactyl/power', function (Request $request, Service $service) {
        if (!$service->product?->server || $service->product->server->extension !== 'PterodactylSSO') {
            abort(404);
        }

        $signal = strtolower((string) $request->input('signal', ''));
        $allowed = ['start', 'stop', 'restart', 'kill'];
        if (!in_array($signal, $allowed, true)) {
            return response()->json([
                'message' => 'Invalid power signal.',
            ], 422);
        }

        try {
            $payload = ExtensionHelper::callService($service, 'sendPowerSignal', [$signal]);
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'message' => 'Unable to send power signal right now.',
            ], 422);
        }

        return response()->json($payload ?? ['message' => ucfirst($signal) . ' signal sent.']);
    })->name('services.pterodactyl.power');

    Route::post('/services/{service}/pterodactyl/password/generate', function (Service $service) {
        if (!$service->product?->server || $service->product->server->extension !== 'PterodactylSSO') {
            abort(404);
        }

        $redirect = redirect()->route('services.show', [
            'service' => $service,
            'tab' => 'generate_password',
        ]);

        try {
            $result = ExtensionHelper::callService($service, 'generateNewPasswordAction');

            return $redirect->with('pterodactyl_password_result', $result);
        } catch (\Throwable $e) {
            report($e);

            return $redirect->with('pterodactyl_password_result', [
                'success' => false,
                'message' => 'Failed to generate new password. Please try again.',
            ]);
        }
    })->name('services.pterodactyl.password.generate');

    Route::post('/services/{service}/pterodactyl/admin/properties', function (Request $request, Service $service) {
        if (!$service->product?->server || $service->product->server->extension !== 'PterodactylSSO') {
            abort(404);
        }

        $actor = $request->user();
        if (!$actor || is_null($actor->role_id)) {
            abort(403);
        }

        $redirect = redirect()->route('services.show', [
            'service' => $service,
            'tab' => 'edit_server_properties',
        ]);

        try {
            $result = ExtensionHelper::callService($service, 'updateServerPropertiesPayload', [$request->all()]);

            return $redirect->with('pterodactyl_edit_properties_result', $result);
        } catch (\Throwable $e) {
            report($e);

            return $redirect->with('pterodactyl_edit_properties_result', [
                'success' => false,
                'title' => 'Update Failed',
                'messages' => ['Unable to update server properties right now. Please try again.'],
            ]);
        }
    })->name('services.pterodactyl.admin.update-properties');
});
