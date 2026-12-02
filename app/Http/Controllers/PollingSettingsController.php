<?php

namespace App\Http\Controllers;

use App\Models\GlobalPollingSetting;
use Illuminate\Http\Request;

class PollingSettingsController extends Controller
{
    public function edit(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $user = $request->user();

        $setting = GlobalPollingSetting::firstOrCreate(
            ['key' => 'heartbeat_interval_seconds'],
            [
                'value' => 30,
                'updated_by' => $user->id,
            ],
        );

        return view('settings.polling', [
            'organization' => $organization,
            'user' => $user,
            'pollingInterval' => (int) $setting->value,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'polling_interval_seconds' => ['required', 'integer', 'min:30', 'max:600'],
        ]);

        $organization = $request->attributes->get('organization');
        $user = $request->user();

        $value = (int) $request->input('polling_interval_seconds');

        GlobalPollingSetting::updateOrCreate(
            ['key' => 'heartbeat_interval_seconds'],
            [
                'value' => max(30, min(600, $value)),
                'updated_by' => $user->id,
            ],
        );

        return back()->with('success', 'Polling interval updated to ' . $value . ' seconds.');
    }
}
