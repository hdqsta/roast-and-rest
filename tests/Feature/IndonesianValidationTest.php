<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Staff\ModifierManager;
use App\Livewire\Staff\ProductManager;
use App\Livewire\Staff\StaffManager;
use App\Livewire\Staff\TableManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndonesianValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  class-string  $component
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $messages
     */
    #[DataProvider('staffForms')]
    public function test_staff_form_errors_are_indonesian(string $component, string $action, array $input, array $messages): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        $errors = Livewire::actingAs($admin)->test($component)->set($input)->call($action)->errors();

        foreach ($messages as $field => $message) {
            $this->assertSame($message, $errors->first($field));
        }
    }

    public static function staffForms(): array
    {
        return [
            'product' => [ProductManager::class, 'saveProduct', [
                'name' => '', 'category_id' => '999', 'price' => '-1', 'sort_order' => -1, 'selectedModifierGroups' => [999],
            ], [
                'name' => 'Nama wajib diisi.',
                'category_id' => 'Kategori yang dipilih tidak ada.',
                'price' => 'Harga minimal 0.',
                'sort_order' => 'Urutan tampil minimal 0.',
                'selectedModifierGroups.0' => 'Grup modifier yang dipilih tidak ada.',
            ]],
            'category' => [ProductManager::class, 'saveCategory', ['categoryName' => ''], [
                'categoryName' => 'Nama kategori wajib diisi.',
            ]],
            'modifier group' => [ModifierManager::class, 'saveGroup', ['groupName' => '', 'minSelect' => -1, 'maxSelect' => 0], [
                'groupName' => 'Nama grup wajib diisi.',
                'minSelect' => 'Min. pilihan minimal 0.',
                'maxSelect' => 'Maks. pilihan minimal 1.',
            ]],
            'modifier option' => [ModifierManager::class, 'saveOption', ['optionName' => str_repeat('a', 101), 'optionSortOrder' => -1], [
                'optionName' => 'Nama opsi maksimal 100 karakter.',
                'optionSortOrder' => 'Urutan tampil minimal 0.',
            ]],
            'table' => [TableManager::class, 'saveTable', ['number' => ''], [
                'number' => 'Nomor meja wajib diisi.',
            ]],
            'staff' => [StaffManager::class, 'saveStaff', [
                'username' => 'HURUF', 'email' => 'bukan-email', 'role' => 'x', 'password' => 'abc', 'password_confirmation' => 'abd',
            ], [
                'username' => 'Username harus huruf kecil.',
                'email' => 'Email harus berupa alamat email yang benar.',
                'role' => 'Peran yang dipilih tidak valid.',
                'password' => 'Ulangan kata sandi tidak sama.',
            ]],
        ];
    }

    public function test_login_errors_are_indonesian(): void
    {
        $login = Volt::test('pages.auth.login')->call('login');

        $this->assertSame('Username atau email wajib diisi.', $login->errors()->first('form.email'));
        $this->assertSame('Kata sandi wajib diisi.', $login->errors()->first('form.password'));

        $login->set('form.email', 'ngasal')->set('form.password', 'ngasal')->call('login');

        $this->assertSame('Username, email, atau kata sandi salah.', $login->errors()->first('form.email'));
    }
}
