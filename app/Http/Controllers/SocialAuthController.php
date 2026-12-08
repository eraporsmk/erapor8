<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    public static function getClientId(): ?string
    {
        return get_setting('google_client_id') ?: config('services.google.client_id');
    }

    public static function getClientSecret(): ?string
    {
        $stored = get_setting('google_client_secret');
        if ($stored) {
            try {
                return Crypt::decryptString($stored);
            } catch (\Throwable $e) {
                return $stored;
            }
        }

        return config('services.google.client_secret');
    }

    public static function isEnabled(): bool
    {
        $enabledSetting = get_setting('google_oauth_enabled');
        $isEnabled = $enabledSetting !== null
            ? filter_var($enabledSetting, FILTER_VALIDATE_BOOLEAN)
            : (bool) env('GOOGLE_OAUTH_ENABLED', false);

        return $isEnabled
            && !empty(self::getClientId())
            && !empty(self::getClientSecret());
    }

    public static function isBelajarOnly(): bool
    {
        $setting = get_setting('google_belajar_only');
        if ($setting === null) {
            return true;
        }

        return filter_var($setting, FILTER_VALIDATE_BOOLEAN);
    }

    private function configureGoogleDriver(): void
    {
        config([
            'services.google' => [
                'client_id' => self::getClientId(),
                'client_secret' => self::getClientSecret(),
                'redirect' => url('/auth/google/callback'),
            ],
        ]);
    }

    private function googleDriver()
    {
        $this->configureGoogleDriver();
        $driver = Socialite::driver('google');

        $caInfo = ini_get('curl.cainfo') ?: ini_get('openssl.cafile');
        $hasValidCa = !empty($caInfo) && file_exists($caInfo);

        if (!$hasValidCa && method_exists($driver, 'setHttpClient')) {
            $driver->setHttpClient(new \GuzzleHttp\Client([
                'verify' => false,
                'timeout' => 15,
            ]));
        }

        return $driver;
    }

    private function isAllowedDomain(string $email): bool
    {
        if (!self::isBelajarOnly()) {
            return true;
        }

        $lower = strtolower(trim($email));

        return Str::endsWith($lower, '.belajar.id') || $lower === 'belajar.id';
    }

    public function redirect(Request $request)
    {
        if (!self::isEnabled()) {
            return redirect('/login?oauth_error=' . urlencode('Login Google / belajar.id belum diaktifkan oleh Admin.'));
        }

        $semesterId = $request->query('semester_id')
            ?: Semester::where('periode_aktif', 1)->first()?->semester_id;

        session(['oauth_semester_id' => $semesterId]);
        session()->forget('oauth_link_user_id');

        if ($request->filled('link_token')) {
            $linkUserId = Cache::pull('oauth_link:' . $request->query('link_token'));
            if (!$linkUserId) {
                return redirect('/profile?oauth_error=' . urlencode('Sesi penautan akun telah kedaluwarsa. Silakan coba lagi.'));
            }
            session(['oauth_link_user_id' => $linkUserId]);
        }

        return $this->googleDriver()->redirect();
    }

    public function callback(Request $request)
    {
        if (!self::isEnabled()) {
            return redirect('/login?oauth_error=' . urlencode('Login Google / belajar.id belum diaktifkan.'));
        }

        $linkUserId = session()->pull('oauth_link_user_id');
        $semesterId = session()->pull('oauth_semester_id')
            ?: Semester::where('periode_aktif', 1)->first()?->semester_id;

        try {
            $googleUser = $this->googleDriver()->user();
        } catch (\Throwable $e) {
            Log::error('Google OAuth callback error', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);
            $target = $linkUserId ? '/profile' : '/login';
            $msg = 'Autentikasi Google gagal atau dibatalkan.';
            if (config('app.debug') && $e->getMessage()) {
                $msg .= ' (' . Str::limit($e->getMessage(), 120) . ')';
            }
            return redirect($target . '?oauth_error=' . urlencode($msg));
        }

        $googleEmail = strtolower(trim((string) $googleUser->getEmail()));
        $googleId = (string) $googleUser->getId();

        if (!$googleEmail || !$googleId) {
            $target = $linkUserId ? '/profile' : '/login';
            return redirect($target . '?oauth_error=' . urlencode('Akun Google tidak memiliki informasi email yang valid.'));
        }

        if (!$this->isAllowedDomain($googleEmail)) {
            $target = $linkUserId ? '/profile' : '/login';
            return redirect($target . '?oauth_error=' . urlencode('Hanya akun dengan domain *.belajar.id yang diizinkan untuk login.'));
        }

        if ($linkUserId) {
            $user = User::find($linkUserId);
            if (!$user) {
                return redirect('/profile?oauth_error=' . urlencode('Akun pengguna tidak ditemukan.'));
            }

            $user->update([
                'google_id' => $googleId,
                'email_belajar' => $googleEmail,
            ]);

            return redirect('/profile?oauth_linked=1');
        }

        $users = User::where('google_id', $googleId)
            ->orWhereRaw('LOWER(email_belajar) = ?', [$googleEmail])
            ->orWhereRaw('LOWER(email) = ?', [$googleEmail])
            ->get();

        if ($users->isEmpty()) {
            return redirect('/login?oauth_error=' . urlencode('Akun Google (' . $googleEmail . ') belum terdaftar atau tertaut di e-Rapor.'));
        }

        foreach ($users as $matchedUser) {
            if (empty($matchedUser->google_id)) {
                $matchedUser->update(['google_id' => $googleId]);
            }
        }

        if ($users->count() === 1) {
            $user = $users->first();
            $code = Str::random(64);
            Cache::put("oauth_exchange:{$code}", [
                'user_id' => $user->user_id,
                'semester_id' => $semesterId,
            ], now()->addSeconds(60));

            return redirect('/login?oauth_code=' . $code);
        }

        $selectToken = Str::random(64);
        Cache::put("oauth_select:{$selectToken}", [
            'user_ids' => $users->pluck('user_id')->values()->all(),
            'semester_id' => $semesterId,
        ], now()->addSeconds(120));

        return redirect('/login?oauth_select=' . $selectToken);
    }

    public function exchange(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        $payload = Cache::pull('oauth_exchange:' . $request->input('code'));
        if (!$payload || empty($payload['user_id'])) {
            return response()->json([
                'message' => 'Kode autentikasi tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        $user = User::find($payload['user_id']);
        if (!$user) {
            return response()->json([
                'message' => 'Pengguna tidak ditemukan.',
            ], 422);
        }

        $semesterId = $payload['semester_id']
            ?: Semester::where('periode_aktif', 1)->first()?->semester_id;

        $request->merge(['semester_id' => $semesterId]);

        return response()->json(app(AuthController::class)->loggedUser($user));
    }

    public function accounts(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
        ]);

        $payload = Cache::get('oauth_select:' . $request->input('token'));
        if (!$payload || empty($payload['user_ids'])) {
            return response()->json([
                'message' => 'Sesi pemilihan akun tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        $semester = Semester::find($payload['semester_id']);
        $team = $semester ? Team::where('name', $semester->nama)->first() : null;

        $accounts = User::whereIn('user_id', $payload['user_ids'])
            ->get()
            ->map(function (User $user) use ($team) {
                $roles = [];
                if ($team) {
                    $roles = $user->rolesTeams()
                        ->wherePivot('team_id', $team->id)
                        ->pluck('display_name')
                        ->values()
                        ->all();
                }
                if (empty($roles)) {
                    if ($user->sekolah_id && !$user->peserta_didik_id && !$user->guru_id) {
                        $roles = ['Administrator'];
                    } elseif ($user->guru_id) {
                        $roles = ['Guru / PTK'];
                    } elseif ($user->peserta_didik_id) {
                        $roles = ['Peserta Didik'];
                    }
                }

                return [
                    'user_id' => $user->user_id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $roles,
                ];
            })
            ->values()
            ->all();

        return response()->json(['accounts' => $accounts]);
    }

    public function selectAccount(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'user_id' => 'required|string',
        ]);

        $cacheKey = 'oauth_select:' . $request->input('token');
        $payload = Cache::get($cacheKey);
        if (!$payload || empty($payload['user_ids']) || !in_array($request->input('user_id'), $payload['user_ids'], true)) {
            return response()->json([
                'message' => 'Pilihan akun tidak valid atau sesi telah kedaluwarsa.',
            ], 422);
        }

        $user = User::find($request->input('user_id'));
        if (!$user) {
            return response()->json([
                'message' => 'Pengguna tidak ditemukan.',
            ], 422);
        }

        Cache::forget($cacheKey);

        $semesterId = $payload['semester_id']
            ?: Semester::where('periode_aktif', 1)->first()?->semester_id;

        $request->merge(['semester_id' => $semesterId]);

        return response()->json(app(AuthController::class)->loggedUser($user));
    }

    public function createLinkToken(Request $request)
    {
        if (!self::isEnabled()) {
            return response()->json([
                'message' => 'Fitur login belajar.id belum diaktifkan oleh Admin.',
            ], 422);
        }

        $token = Str::random(48);
        Cache::put("oauth_link:{$token}", $request->user()->user_id, now()->addMinutes(5));

        return response()->json([
            'link_token' => $token,
            'redirect_url' => url('/auth/google/redirect?link_token=' . $token),
        ]);
    }

    public function unlink(Request $request)
    {
        $request->user()->update([
            'google_id' => null,
            'email_belajar' => null,
        ]);

        return response()->json([
            'message' => 'Tautan akun belajar.id berhasil diputuskan.',
        ]);
    }
}
