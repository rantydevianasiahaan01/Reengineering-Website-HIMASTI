<?php

namespace Tests\Feature;

use App\Models\Anggota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SdiCredentialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.oidc.enabled' => false,
            'services.users_service.base_url' => 'https://service-users.test/api/v1',
            'services.users_service.token' => '',
            'services.users_service.system_id' => 'himasti',
            'services.users_service.allow_demo_login' => false,
        ]);
    }

    public function test_login_kredensial_sdi_berhasil_dan_membuat_anggota(): void
    {
        Http::fake([
            'https://service-users.test/api/v1/auth/login' => Http::response([
                'status' => 'success',
                'message' => 'Login berhasil.',
                'data' => ['token' => 'sdi-token-abc'],
            ]),
            'https://service-users.test/api/v1/users/me' => Http::response([
                'status' => 'success',
                'message' => 'Berhasil mengambil data.',
                'data' => ['user' => $this->informatikaUser()],
            ]),
        ]);

        $response = $this->post('/login/anggota', [
            'sdi_identifier' => '11S25099',
            'password' => 'kata-sandi-sdi',
        ]);

        $response->assertRedirect('/portal/dashboard');
        $response->assertSessionHas('success');

        $this->assertNotNull(session('anggota_id'));
        $this->assertSame('sdi-token-abc', session('oidc_access_token'));
        $this->assertNull(session('sdi_pending_login'));
        $this->assertDatabaseHas('anggota', [
            'nim' => '11S25099',
            'nama' => 'Ahmad Informatika',
            'program_studi' => 'Informatika',
            'status' => Anggota::STATUS_AKTIF,
        ]);

        Http::assertSent(function (HttpClientRequest $request) {
            return str_ends_with($request->url(), '/auth/login')
                && $request['username'] === 'ifs25099'
                && $request['password'] === 'kata-sandi-sdi'
                && $request['system_id'] === 'himasti';
        });
    }

    public function test_login_kredensial_sdi_gagal_tidak_membuat_sesi_anggota(): void
    {
        Http::fake([
            'https://service-users.test/api/v1/auth/login' => Http::response([
                'status' => 'fail',
                'message' => 'Kata sandi yang digunakan tidak sesuai.',
            ], 401),
        ]);

        $response = $this->from('/login?tab=anggota')->post('/login/anggota', [
            'sdi_identifier' => '11S25099',
            'password' => 'salah',
        ]);

        $response->assertRedirect('/login?tab=anggota');
        $response->assertSessionHas('error');
        $this->assertNull(session('anggota_id'));
        $this->assertNull(session('oidc_access_token'));
        $this->assertDatabaseMissing('anggota', ['nim' => '11S25099']);
    }

    public function test_login_dengan_email_sdi_dipetakan_ke_username(): void
    {
        Http::fake([
            'https://service-users.test/api/v1/auth/login' => Http::response([
                'status' => 'success',
                'data' => ['token' => 'sdi-token-email'],
            ]),
            'https://service-users.test/api/v1/users/me' => Http::response([
                'status' => 'success',
                'data' => ['user' => $this->informatikaUser()],
            ]),
        ]);

        $this->post('/login/anggota', [
            'sdi_identifier' => 'ifs25099@students.del.ac.id',
            'password' => 'kata-sandi-sdi',
        ])->assertRedirect('/portal/dashboard');

        Http::assertSent(function (HttpClientRequest $request) {
            return str_ends_with($request->url(), '/auth/login')
                && $request['username'] === 'ifs25099';
        });
    }

    public function test_login_kredensial_sdi_menampilkan_pesan_layanan_saat_api_error(): void
    {
        Http::fake([
            'https://service-users.test/api/v1/auth/login' => Http::response([
                'status' => 'error',
                'message' => 'Internal server error.',
            ], 500),
        ]);

        $response = $this->from('/login?tab=anggota')->post('/login/anggota', [
            'sdi_identifier' => '11S25099',
            'password' => 'kata-sandi-sdi',
        ]);

        $response->assertRedirect('/login?tab=anggota');
        $response->assertSessionHas('error');
        $this->assertStringContainsString('tidak dapat diproses', (string) session('error'));
        $this->assertNull(session('anggota_id'));
    }

    public function test_login_kredensial_sdi_menampilkan_pesan_rate_limit(): void
    {
        Http::fake([
            'https://service-users.test/api/v1/auth/login' => Http::response([
                'status' => 'fail',
                'message' => 'Terlalu banyak upaya untuk login, silahkan coba beberapa saat lagi.',
            ], 429),
        ]);

        $response = $this->from('/login?tab=anggota')->post('/login/anggota', [
            'sdi_identifier' => '11S25099',
            'password' => 'kata-sandi-sdi',
        ]);

        $response->assertRedirect('/login?tab=anggota');
        $response->assertSessionHas('error');
        $this->assertStringContainsString('Terlalu banyak percobaan', (string) session('error'));
        $this->assertNull(session('anggota_id'));
    }

    public function test_login_kredensial_sdi_menolak_akun_di_luar_informatika(): void
    {
        Http::fake([
            'https://service-users.test/api/v1/auth/login' => Http::response([
                'status' => 'success',
                'data' => ['token' => 'sdi-token-non-if'],
            ]),
            'https://service-users.test/api/v1/users/me' => Http::response([
                'status' => 'success',
                'data' => ['user' => [
                    'name' => 'Bukan Informatika',
                    'username' => 'aim26003',
                    'email' => 'aim26003@students.del.ac.id',
                    'alias' => 'Mahasiswa',
                    'nim' => '21S26003',
                ]],
            ]),
        ]);

        $response = $this->post('/login/anggota', [
            'sdi_identifier' => 'aim26003',
            'password' => 'rahasia',
        ]);

        $response->assertRedirect('/login?tab=anggota');
        $response->assertSessionHas('error');
        $this->assertStringContainsString('Informatika', (string) session('error'));
        $this->assertNull(session('anggota_id'));
        $this->assertDatabaseMissing('anggota', ['nim' => '21S26003']);
    }

    public function test_login_sdi_yang_membutuhkan_totp_dilanjutkan_di_halaman_verifikasi(): void
    {
        $meCalls = 0;

        Http::fake([
            'https://service-users.test/api/v1/auth/login' => Http::response([
                'status' => 'success',
                'data' => ['token' => 'sdi-token-totp'],
            ]),
            'https://service-users.test/api/v1/users/me' => function () use (&$meCalls) {
                $meCalls++;

                if ($meCalls === 1) {
                    return Http::response([
                        'status' => 'fail',
                        'message' => 'Verifikasi TOTP diperlukan.',
                    ], 401);
                }

                return Http::response([
                    'status' => 'success',
                    'data' => ['user' => $this->informatikaUser()],
                ]);
            },
            'https://service-users.test/api/v1/auth/totp/setup' => Http::response([
                'status' => 'success',
                'data' => ['qrCode' => 'data:image/png;base64,AAAA'],
            ]),
            'https://service-users.test/api/v1/auth/totp/verify' => Http::response([
                'status' => 'success',
                'message' => 'Verifikasi berhasil.',
                'data' => [],
            ]),
        ]);

        $this->post('/login/anggota', [
            'sdi_identifier' => '11S25099',
            'password' => 'kata-sandi-sdi',
        ])->assertRedirect('/login/sdi-totp');

        $this->assertNotNull(session('sdi_pending_login'));
        $this->assertNull(session('anggota_id'));

        $page = $this->get('/login/sdi-totp')->assertStatus(200)->viewData('page');
        $this->assertSame('himasti/Auth/SdiTotp', $page['component']);
        $this->assertSame('data:image/png;base64,AAAA', $page['props']['qrCode'] ?? null);

        $this->post('/login/sdi-totp', ['code' => '123456'])
            ->assertRedirect('/portal/dashboard');

        $this->assertNotNull(session('anggota_id'));
        $this->assertNull(session('sdi_pending_login'));

        Http::assertSent(function (HttpClientRequest $request) {
            return str_ends_with($request->url(), '/auth/totp/verify')
                && $request['code'] === '123456';
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function informatikaUser(): array
    {
        return [
            'id' => 'user-uuid-99',
            'name' => 'Ahmad Informatika',
            'username' => 'ifs25099',
            'email' => 'ifs25099@students.del.ac.id',
            'alias' => 'Mahasiswa',
            'nim' => '11S25099',
            'angkatan' => 2025,
            'photo' => '',
            'whatsapp' => '081234567890',
        ];
    }
}
