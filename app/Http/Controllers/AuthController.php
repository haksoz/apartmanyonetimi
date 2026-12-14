<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserQuotaOverride;
use App\Support\AccountEntry;
use App\Support\LegalConsent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'Giriş bilgileri hatalı.',
            ])->onlyInput('email');
        }

        if ($request->user()->deactivated_at) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Bu hesap pasif.',
            ])->onlyInput('email');
        }

        if (! $request->user()->isActivated()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Bu hesap henüz daveti kabul etmedi. Davet bağlantısını kullanın.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        return app(AccountEntry::class)->redirect($request->user());
    }

    public function showRegister($package = null)
    {
        if (! SystemSetting::registrationEnabled()) {
            return response()->view('auth.registration-closed', [], 403);
        }
        if (! session()->has('register_challenge')) {
            $this->refreshHumanChallenge();
        }

        $challenge = session('register_challenge');

        return view('auth.register', [
            'challengeA' => $challenge['a'],
            'challengeB' => $challenge['b'],
        ]);
    }

    public function register(Request $request)
    {
        if (! SystemSetting::registrationEnabled()) {
            return response()->view('auth.registration-closed', [], 403);
        }
        $emailRules = ['bail', 'required', 'string', 'max:100', 'email', 'ascii'];

        if (Validator::make($request->only('email'), ['email' => $emailRules])->passes()) {
            $existing = User::query()->where('email', $request->input('email'))->first();

            if ($existing) {
                return $this->existingAccountResponse($request, $existing);
            }
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => [...$emailRules, 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^[1-9][0-9]{9}$/D'],
            'password' => ['bail', 'required', 'string', 'min:8', function ($attribute, $value, $fail) {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Şifre en fazla 72 bayt olabilir ve NUL karakteri içeremez.');
                }
            }, 'confirmed'],
            'human_answer' => ['required', 'integer', 'between:4,18'],
            'company' => ['prohibited'],
            'accept_membership' => ['accepted'],
            'accept_privacy' => ['accepted'],
        ], [
            'name.required' => 'Adınızı ve soyadınızı girin.',
            'name.max' => 'Ad soyad en fazla 60 karakter olabilir.',
            'email.required' => 'E-posta adresinizi girin.',
            'email.string' => 'Geçerli bir e-posta adresi girin.',
            'email.max' => 'E-posta adresi en fazla 100 karakter olabilir.',
            'email.email' => 'Geçerli bir e-posta adresi girin.',
            'email.ascii' => 'E-posta adresinde yalnızca ASCII karakterler kullanın.',
            'email.unique' => 'Bu e-posta adresi zaten kullanılıyor.',
            'phone.required' => 'Telefon numaranızı girin.',
            'password.required' => 'Şifrenizi girin.',
            'password.min' => 'Şifre en az 8 karakter olmalıdır.',
            'password.confirmed' => 'Şifre ve şifre tekrarı eşleşmiyor.',
            'human_answer.required' => 'Güvenlik sorusunu yanıtlayın.',
            'human_answer.integer' => 'Güvenlik sorusuna tam sayı ile yanıt verin.',
            'human_answer.between' => 'Güvenlik sorusunun yanıtı 4 ile 18 arasında olmalıdır.',
            'company.prohibited' => 'Kayıt doğrulanamadı. Lütfen tekrar deneyin.',
            'accept_membership.accepted' => 'Devam etmek için üyelik sözleşmesini kabul edin.',
            'phone.regex' => 'Telefonu başında 0 olmadan 10 hane girin. Örnek: 5551234567.',
            'accept_privacy.accepted' => 'Devam etmek için Gizlilik ve KVKK Aydınlatma Metnini okuduğunuzu doğrulayın.',
        ]);

        $challenge = session('register_challenge');
        $openedAt = (int) ($challenge['opened_at'] ?? 0);

        if (! is_array($challenge)) {
            $this->refreshHumanChallenge();

            return back()->withErrors([
                'human_answer' => 'Kayıt doğrulanamadı. Lütfen tekrar deneyin.',
            ])->onlyInput('name', 'email', 'phone', 'accept_membership', 'accept_privacy');
        }

        if (now()->timestamp - $openedAt < 3) {
            return back()->withErrors([
                'human_answer' => 'Form çok hızlı gönderildi. Lütfen güvenlik sorusunu yanıtlayıp tekrar deneyin.',
            ])->onlyInput('name', 'email', 'phone', 'accept_membership', 'accept_privacy');
        }

        if ((int) $validated['human_answer'] !== (int) $challenge['sum']) {
            $this->refreshHumanChallenge();

            return back()->withErrors([
                'human_answer' => 'Güvenlik sorusu hatalı. Yeni soruyu yanıtlayın.',
            ])->onlyInput('name', 'email', 'phone', 'accept_membership', 'accept_privacy');
        }

        $consent = app(LegalConsent::class);
        $documents = $consent->validateMembershipDocuments($request);

        session()->forget('register_challenge');

        $user = DB::transaction(function () use ($validated, $consent, $documents, $request) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'password' => $validated['password'],
                'role' => 'manager',
                'activated_at' => now(),
            ]);

            UserQuotaOverride::query()->create([
                'user_id' => $user->id,
                'max_apartments' => 1,
            ]);

            $consent->recordMembershipDocuments($user, $request, $documents);

            return $user;
        });

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->route('subscriber.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function existingAccountResponse(Request $request, User $existing)
    {
        if (! $existing->isActivated()) {
            return back()->withErrors([
                'email' => 'Bu e-posta için bir davet duruyor. Size iletilen davet bağlantısını kullanın.',
            ])->onlyInput('name', 'email');
        }

        $request->session()->put('open_apartment_requested', true);

        return redirect()
            ->route('login')
            ->with('status', 'Bu e-posta ile hesabınız var, giriş yapın.');
    }

    private function refreshHumanChallenge(): void
    {
        $a = random_int(2, 9);
        $b = random_int(2, 9);

        session([
            'register_challenge' => [
                'a' => $a,
                'b' => $b,
                'sum' => $a + $b,
                'opened_at' => now()->timestamp,
            ],
        ]);
    }
}
