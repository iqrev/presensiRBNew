<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\Request;

class SystemSettingController extends Controller
{
    public function index()
    {
        $settings = SystemSetting::all()->keyBy('key');
        return view('admin.settings.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'jam_masuk'                  => 'required|date_format:H:i',
            'jam_pulang'                 => 'required|date_format:H:i',
            'toleransi_terlambat_menit'  => 'required|integer|min:0|max:120',
            'maks_terlambat_menit'       => 'required|integer|min:0|max:480',
            'maks_terlambat_per_bulan'   => 'required|integer|min:0|max:31',
            'nama_kantor'                => 'required|string|max:255',
        ]);

        $keys = ['jam_masuk', 'jam_pulang', 'toleransi_terlambat_menit', 'maks_terlambat_menit', 'maks_terlambat_per_bulan', 'nama_kantor'];
        foreach ($request->only($keys) as $key => $value) {
            SystemSetting::set($key, $value);
        }

        return redirect()->route('admin.settings.index')
            ->with('success', 'Pengaturan sistem berhasil disimpan.');
    }
}
