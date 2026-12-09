<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Aturan keterlambatan:
 * - Terlambat  : check-in setelah jam_masuk + toleransi_terlambat_menit.
 * - Batas menit: maks_terlambat_menit, dihitung dari jam_masuk (0 = nonaktif).
 * - Batas kali : maks_terlambat_per_bulan, jumlah hari terlambat dalam satu bulan (0 = nonaktif).
 * Batas menit hanya memunculkan peringatan. Saat jumlah terlambat bulan ini mencapai batas kali,
 * check-in itu tetap tercatat lalu akses presensi karyawan diblokir (users.late_blocked_at)
 * sampai admin membuka blokir.
 */
class LatePolicyService
{
    public const DEFAULT_MAX_MINUTES   = 60;
    public const DEFAULT_MAX_PER_MONTH = 3;

    public function jamMasuk(): string
    {
        return (string) SystemSetting::get('jam_masuk', '08:00');
    }

    public function tolerance(): int
    {
        return (int) SystemSetting::get('toleransi_terlambat_menit', 15);
    }

    public function maxMinutes(): int
    {
        return (int) SystemSetting::get('maks_terlambat_menit', self::DEFAULT_MAX_MINUTES);
    }

    public function maxPerMonth(): int
    {
        return (int) SystemSetting::get('maks_terlambat_per_bulan', self::DEFAULT_MAX_PER_MONTH);
    }

    /** Batas jam dianggap terlambat (jam_masuk + toleransi), format H:i:s. */
    public function lateCutoffTime(): string
    {
        return Carbon::parse($this->jamMasuk())->addMinutes($this->tolerance())->format('H:i:s');
    }

    public function isLate(CarbonInterface $checkInTime): bool
    {
        return $checkInTime->format('H:i:s') > $this->lateCutoffTime();
    }

    /** Menit terlambat dihitung dari jam masuk (0 jika masih dalam toleransi). */
    public function minutesLate(CarbonInterface $checkInTime): int
    {
        if (!$this->isLate($checkInTime)) {
            return 0;
        }

        $start = Carbon::parse($checkInTime->format('Y-m-d') . ' ' . $this->jamMasuk());

        return (int) floor($start->diffInSeconds($checkInTime, true) / 60);
    }

    /**
     * Pesan selisih waktu check-in terhadap jam masuk, mis. "Kamu masuk lebih awal 12 menit dari jam masuk (08:00)."
     * Selisih dibulatkan ke menit penuh (detik diabaikan).
     *
     * @return array{text: string, late: bool}
     */
    public function punctualityMessage(CarbonInterface $checkInTime): array
    {
        $jamMasuk = Carbon::parse($checkInTime->format('Y-m-d') . ' ' . $this->jamMasuk());
        $label    = $jamMasuk->format('H:i');
        $diff     = (int) floor($jamMasuk->diffInSeconds($checkInTime, true) / 60);

        if ($diff === 0) {
            return ['text' => "Kamu masuk tepat waktu sesuai jam masuk ({$label}).", 'late' => false];
        }

        if ($checkInTime->lessThan($jamMasuk)) {
            return ['text' => "Kamu masuk lebih awal {$diff} menit dari jam masuk ({$label}).", 'late' => false];
        }

        $note = $this->isLate($checkInTime) ? '' : ' Masih dalam toleransi.';

        return ['text' => "Kamu telat {$diff} menit dari jam masuk ({$label}).{$note}", 'late' => true];
    }

    public function exceedsMinuteLimit(CarbonInterface $checkInTime): bool
    {
        $max = $this->maxMinutes();

        return $max > 0 && $this->minutesLate($checkInTime) > $max;
    }

    /** Jumlah hari terlambat karyawan pada bulan dari $month. */
    public function monthlyLateCount(User $user, ?CarbonInterface $month = null): int
    {
        return $this->lateCheckInsQuery($month)->where('user_id', $user->id)->count();
    }

    /**
     * Karyawan yang jumlah terlambatnya bulan ini sudah mencapai batas.
     *
     * @return Collection<int, array{user: User, count: int}>
     */
    public function employeesOverMonthlyLimit(?CarbonInterface $month = null): Collection
    {
        $max = $this->maxPerMonth();
        if ($max <= 0) {
            return collect();
        }

        $counts = $this->lateCheckInsQuery($month)
            ->selectRaw('user_id, COUNT(*) as late_count')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) >= ?', [$max])
            ->pluck('late_count', 'user_id');

        if ($counts->isEmpty()) {
            return collect();
        }

        return User::whereIn('id', $counts->keys())->orderBy('name')->get()
            ->map(fn (User $user) => ['user' => $user, 'count' => (int) $counts[$user->id]])
            ->sortByDesc('count')
            ->values();
    }

    /**
     * Peringatan untuk sebuah check-in yang baru saja tercatat.
     *
     * @return string[]
     */
    public function warningsFor(Attendance $checkIn): array
    {
        if ($checkIn->type !== 'check_in' || $checkIn->status !== 'valid' || !$this->isLate($checkIn->attendance_time)) {
            return [];
        }

        $warnings = [];
        $minutes  = $this->minutesLate($checkIn->attendance_time);

        if ($this->exceedsMinuteLimit($checkIn->attendance_time)) {
            $warnings[] = "Anda terlambat {$minutes} menit, melewati batas maksimal {$this->maxMinutes()} menit.";
        }

        $maxPerMonth = $this->maxPerMonth();
        if ($maxPerMonth > 0) {
            $count = $this->monthlyLateCount($checkIn->user, $checkIn->attendance_time);
            if ($count >= $maxPerMonth) {
                $warnings[] = "Ini keterlambatan ke-{$count} bulan ini (batas maksimal {$maxPerMonth} kali). Akses presensi Anda dinonaktifkan. Silakan hubungi admin.";
            } elseif ($count === $maxPerMonth - 1) {
                $warnings[] = "Ini keterlambatan ke-{$count} bulan ini. Jika terlambat sekali lagi, akses presensi Anda akan dinonaktifkan.";
            }
        }

        return $warnings;
    }

    /**
     * Blokir akses presensi bila check-in terlambat ini membuat jumlah terlambat bulan ini mencapai batas.
     */
    public function blockIfLimitReached(Attendance $checkIn): bool
    {
        $max = $this->maxPerMonth();
        if ($max <= 0 || $checkIn->type !== 'check_in' || $checkIn->status !== 'valid'
            || !$this->isLate($checkIn->attendance_time)) {
            return false;
        }

        if ($this->monthlyLateCount($checkIn->user, $checkIn->attendance_time) < $max) {
            return false;
        }

        $checkIn->user->update(['late_blocked_at' => now()]);

        return true;
    }

    private function lateCheckInsQuery(?CarbonInterface $month)
    {
        $month ??= now();

        return Attendance::query()
            ->checkIn()
            ->valid()
            ->whereBetween('attendance_time', [
                $month->copy()->startOfMonth(),
                $month->copy()->endOfMonth(),
            ])
            ->whereTime('attendance_time', '>', $this->lateCutoffTime());
    }
}
