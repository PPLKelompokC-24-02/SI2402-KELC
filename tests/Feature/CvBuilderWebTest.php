<?php

namespace Tests\Feature;

use App\Models\CurriculumVitae;
use App\Models\User;

class CvBuilderWebTest extends ApiTestCase
{
    /**
     * TC-20-01: Membuka halaman pengelolaan data CV
     * Langkah: Login sebagai mahasiswa, kemudian pilih menu CV Builder atau halaman pengelolaan data CV.
     * Expected Result: Halaman pengelolaan data CV berhasil dibuka dan ditampilkan.
     */
    public function test_tc_20_01_membuka_halaman_pengelolaan_data_cv(): void
    {
        $student = $this->user('mahasiswa');

        // Buka halaman menu CV Builder
        $response = $this->actingAs($student, 'web')->get(route('cv.index'));
        $response->assertOk()
            ->assertViewIs('cv.index')
            ->assertSee('CV Builder')
            ->assertSee('Edit Informasi');

        // Buka halaman form edit pengelolaan data CV
        $editResponse = $this->actingAs($student, 'web')->get(route('cv.edit'));
        $editResponse->assertOk()
            ->assertViewIs('cv.edit')
            ->assertSee('Edit Informasi CV Mahasiswa')
            ->assertSee('Simpan Perubahan CV');
    }

    /**
     * TC-20-02: Menambahkan informasi profil dan kontak pribadi
     * Langkah: Isi informasi profil dan kontak pribadi pada form yang tersedia, kemudian simpan data.
     * Expected Result: Informasi profil dan kontak berhasil ditambahkan dan tersimpan.
     */
    public function test_tc_20_02_menambahkan_informasi_profil_dan_kontak_pribadi(): void
    {
        $student = $this->user('mahasiswa');

        $payload = [
            'full_name' => 'Fajar Pratama Mahasiswa',
            'headline' => 'Junior Data Analyst & Business Intelligence',
            'summary' => 'Mahasiswa Sistem Informasi yang berpengalaman mengolah data bisnis dan visualisasi dashboard.',
            'email' => 'fajar.pratama@careercompass.test',
            'phone' => '+62 813-1122-3344',
            'address' => 'Surabaya, Jawa Timur',
            'linkedin_url' => 'https://linkedin.com/in/fajarpratama',
            'portfolio_url' => 'https://fajarpratama.me',
            'github_url' => 'https://github.com/fajarpratama',
        ];

        $response = $this->actingAs($student, 'web')->put(route('cv.update'), $payload);
        $response->assertRedirect(route('cv.index'));
        $response->assertSessionHas('status', 'Informasi CV Mahasiswa berhasil disimpan dan diperbarui.');

        $this->assertDatabaseHas('curriculum_vitaes', [
            'user_id' => $student->id,
            'full_name' => 'Fajar Pratama Mahasiswa',
            'headline' => 'Junior Data Analyst & Business Intelligence',
            'email' => 'fajar.pratama@careercompass.test',
            'phone' => '+62 813-1122-3344',
            'address' => 'Surabaya, Jawa Timur',
        ]);
    }

    /**
     * TC-20-03: Menambahkan informasi pendidikan dan data pendukung CV
     * Langkah: Isi data pendidikan, keterampilan, pengalaman, proyek, dan sertifikasi, kemudian simpan.
     * Expected Result: Seluruh informasi yang dimasukkan berhasil ditambahkan dan tersimpan.
     */
    public function test_tc_20_03_menambahkan_informasi_pendidikan_dan_data_pendukung_cv(): void
    {
        $student = $this->user('mahasiswa');

        $payload = [
            'full_name' => 'Fajar Pratama Mahasiswa',
            'email' => 'fajar.pratama@careercompass.test',
            'educations' => [
                [
                    'institution' => 'Institut Teknologi Telkom Surabaya',
                    'degree' => 'S1',
                    'field_of_study' => 'Sistem Informasi',
                    'start_year' => '2022',
                    'end_year' => '2026',
                    'gpa' => '3.85',
                    'description' => 'Fokus konsentrasi Data Management & Enterprise Architecture.',
                ],
            ],
            'skills' => [
                [
                    'category' => 'Teknis & Analisis Data',
                    'items' => 'SQL, Python, Power BI, Tableau, Excel',
                ],
            ],
            'experiences' => [
                [
                    'position' => 'Data Analyst Intern',
                    'company' => 'PT Solusi Analitika Mandiri',
                    'location' => 'Jakarta (Remote)',
                    'start_date' => 'Jan 2024',
                    'end_date' => 'Jul 2024',
                    'is_current' => false,
                    'description' => 'Mengembangkan dashboard monitoring KPI penjualan.',
                ],
            ],
            'projects' => [
                [
                    'title' => 'Sistem Prediksi Churn Pelanggan',
                    'role' => 'Lead Data Analyst',
                    'period' => '2024',
                    'technologies' => 'Python, Scikit-Learn, Streamlit',
                    'url' => 'https://github.com/fajarpratama/churn-prediction',
                    'description' => 'Membangun model machine learning klasifikasi churn nasabah.',
                ],
            ],
            'certifications' => [
                [
                    'name' => 'Google Data Analytics Certificate',
                    'issuer' => 'Coursera & Google',
                    'issue_date' => '2024',
                    'credential_id' => 'GDA-1029384',
                    'credential_url' => 'https://coursera.org/verify/GDA1029384',
                ],
            ],
        ];

        $response = $this->actingAs($student, 'web')->put(route('cv.update'), $payload);
        $response->assertRedirect(route('cv.index'));

        $cv = CurriculumVitae::where('user_id', $student->id)->firstOrFail();
        $this->assertCount(1, $cv->educations);
        $this->assertSame('Institut Teknologi Telkom Surabaya', $cv->educations[0]['institution']);
        $this->assertCount(1, $cv->skills);
        $this->assertSame('Teknis & Analisis Data', $cv->skills[0]['category']);
        $this->assertCount(1, $cv->experiences);
        $this->assertSame('Data Analyst Intern', $cv->experiences[0]['position']);
        $this->assertCount(1, $cv->projects);
        $this->assertSame('Sistem Prediksi Churn Pelanggan', $cv->projects[0]['title']);
        $this->assertCount(1, $cv->certifications);
        $this->assertSame('Google Data Analytics Certificate', $cv->certifications[0]['name']);
    }

    /**
     * TC-20-04: Memastikan data CV tersimpan sesuai akun mahasiswa
     * Langkah: Login menggunakan akun mahasiswa, masukkan data CV, simpan, lalu buka kembali data menggunakan akun yang sama.
     * Expected Result: Sistem menyimpan data CV dan mengaitkannya dengan akun mahasiswa yang sedang digunakan.
     */
    public function test_tc_20_04_memastikan_data_cv_tersimpan_sesuai_akun_mahasiswa(): void
    {
        $student = $this->user('mahasiswa');

        $this->actingAs($student, 'web')->put(route('cv.update'), [
            'full_name' => 'Nama Khusus Mahasiswa Akun',
            'email' => 'khusus.akun@careercompass.test',
        ]);

        // Verifikasi terikat ke user_id akun mahasiswa
        $cv = $student->fresh()->curriculumVitae;
        $this->assertNotNull($cv);
        $this->assertSame($student->id, $cv->user_id);
        $this->assertSame('Nama Khusus Mahasiswa Akun', $cv->full_name);
    }

    /**
     * TC-20-05: Melihat kembali data CV yang telah tersimpan
     * Langkah: Setelah data berhasil disimpan, buka kembali halaman pengelolaan data CV.
     * Expected Result: Sistem menampilkan kembali data CV yang sebelumnya telah disimpan dengan informasi yang sesuai.
     */
    public function test_tc_20_05_melihat_kembali_data_cv_yang_telah_tersimpan(): void
    {
        $student = $this->user('mahasiswa');

        $this->actingAs($student, 'web')->put(route('cv.update'), [
            'full_name' => 'Rizky Ramadhan',
            'headline' => 'Enterprise System Consultant',
            'email' => 'rizky.ramadhan@careercompass.test',
        ]);

        // Buka kembali halaman CV Builder
        $response = $this->actingAs($student, 'web')->get(route('cv.index'));
        $response->assertOk()
            ->assertSee('Rizky Ramadhan')
            ->assertSee('Enterprise System Consultant')
            ->assertSee('rizky.ramadhan@careercompass.test');
    }

    /**
     * TC-20-06: Mengubah atau memperbarui informasi CV
     * Langkah: Pilih salah satu informasi CV yang telah tersimpan, ubah nilainya, lalu simpan perubahan.
     * Expected Result: Sistem menyimpan perubahan dan menampilkan informasi CV yang telah diperbarui.
     */
    public function test_tc_20_06_mengubah_atau_memperbarui_informasi_cv(): void
    {
        $student = $this->user('mahasiswa');

        // Simpan nilai awal
        $this->actingAs($student, 'web')->put(route('cv.update'), [
            'full_name' => 'Data Awal',
            'headline' => 'Headline Awal',
            'email' => 'awal@careercompass.test',
        ]);

        // Ubah nilainya
        $response = $this->actingAs($student, 'web')->put(route('cv.update'), [
            'full_name' => 'Data Terupdate',
            'headline' => 'Headline Telah Diperbarui',
            'email' => 'terupdate@careercompass.test',
        ]);
        $response->assertRedirect(route('cv.index'));

        // Cek database dan tampilan
        $this->assertDatabaseHas('curriculum_vitaes', [
            'user_id' => $student->id,
            'full_name' => 'Data Terupdate',
            'headline' => 'Headline Telah Diperbarui',
            'email' => 'terupdate@careercompass.test',
        ]);

        $this->actingAs($student, 'web')->get(route('cv.index'))
            ->assertOk()
            ->assertSee('Data Terupdate')
            ->assertSee('Headline Telah Diperbarui');
    }

    /**
     * TC-20-07: Validasi kelengkapan dan format data wajib
     * Langkah: Kosongkan salah satu field wajib atau masukkan data dengan format yang tidak sesuai, kemudian kirim form.
     * Expected Result: Sistem menolak data yang tidak memenuhi ketentuan dan menampilkan validasi pada field terkait.
     */
    public function test_tc_20_07_validasi_kelengkapan_dan_format_data_wajib(): void
    {
        $student = $this->user('mahasiswa');

        $response = $this->actingAs($student, 'web')->put(route('cv.update'), [
            'full_name' => '', // kosong (wajib)
            'email' => 'format-email-salah', // format email tidak valid
        ]);

        $response->assertSessionHasErrors(['full_name', 'email']);
    }

    /**
     * TC-20-08: Mencegah akses data CV milik mahasiswa lain
     * Langkah: Login sebagai Akun A, kemudian coba membuka atau mengubah data CV yang dimiliki Akun B.
     * Expected Result: Sistem menolak akses sehingga Akun A tidak dapat melihat atau mengubah data CV milik Akun B.
     */
    public function test_tc_20_08_mencegah_akses_data_cv_milik_mahasiswa_lain(): void
    {
        $studentA = $this->user('mahasiswa');
        $studentB = User::factory()->create([
            'email' => 'mahasiswa_b@careercompass.test',
            'role_id' => $studentA->role_id,
            'name' => 'Mahasiswa B Rahasia',
        ]);

        // Akun B mengisi data CV
        $this->actingAs($studentB, 'web')->put(route('cv.update'), [
            'full_name' => 'Mahasiswa B Rahasia',
            'email' => 'mahasiswa_b@careercompass.test',
        ]);

        // Akun A login dan mengakses CV Builder
        $response = $this->actingAs($studentA, 'web')->get(route('cv.index'));
        $response->assertOk();
        // Akun A tidak dapat melihat data Akun B
        $response->assertDontSee('Mahasiswa B Rahasia');

        // Pastikan role Admin dan Assessor juga tidak dapat mengakses pengelolaan CV mahasiswa
        $this->actingAs($this->user('admin'), 'web')->get(route('cv.index'))->assertForbidden();
        $this->actingAs($this->user('assessor'), 'web')->get(route('cv.index'))->assertForbidden();
    }

    /**
     * Pengujian Tambahan US-21: Pratinjau & Unduh PDF CV
     */
    public function test_us_21_mahasiswa_can_view_preview_page(): void
    {
        $student = $this->user('mahasiswa');

        $response = $this->actingAs($student, 'web')->get(route('cv.preview'));
        $response->assertOk()
            ->assertViewIs('cv.preview')
            ->assertSee('Kembali ke CV Builder')
            ->assertSee('Unduh File PDF')
            ->assertSee('Ringkasan Profesional');
    }

    public function test_us_21_mahasiswa_can_download_valid_pdf_cv(): void
    {
        $student = $this->user('mahasiswa');

        $response = $this->actingAs($student, 'web')->get(route('cv.download'));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename="CV_', $response->headers->get('Content-Disposition'));

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $content);
        $this->assertStringContainsString('%%EOF', $content);
        $this->assertStringContainsStringIgnoringCase($student->name, $content);
    }
}
