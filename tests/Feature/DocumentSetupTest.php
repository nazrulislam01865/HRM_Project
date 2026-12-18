<?php

use App\Livewire\DocumentRequirements;
use App\Livewire\DocumentSetup;
use App\Livewire\ProfileEdit;
use App\Models\Company;
use App\Models\DocumentRequirement;
use App\Models\EmployeeDocumentType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('document setup lists the built-in documents and HR can add one', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $hr = makeUser($company, ['master-data.manage']);
    $this->actingAs($hr)->get('/document-setup')->assertOk()->assertSee('Résumé / CV')->assertSee('Proof of address')->assertSee('NID / Passport');
    $this->get('/document-requirements')->assertOk()->assertSee('All employees');

    Livewire::test(DocumentSetup::class)->call('openModal')->set('name', 'Tax ID (TIN)')->set('instructions', 'Your TIN certificate.')
        ->call('save')->assertHasNoErrors();
    $type = EmployeeDocumentType::where('name', 'Tax ID (TIN)')->firstOrFail();
    expect($type->key)->toBe('doc_tax_id_tin')->and($type->is_system)->toBeFalse();

    // Built-in documents cannot be deleted; a new one can.
    Livewire::test(DocumentSetup::class)->call('delete', EmployeeDocumentType::where('key', 'resume')->value('id'));
    expect(EmployeeDocumentType::where('key', 'resume')->exists())->toBeTrue();
    Livewire::test(DocumentSetup::class)->call('delete', $type->id);
    expect(EmployeeDocumentType::whereKey($type->id)->exists())->toBeFalse();
});

test('employees cannot open the document setup pages', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $this->actingAs(makeUser($company, ['profile.self']))->get('/document-setup')->assertForbidden();
    $this->get('/document-requirements')->assertForbidden();
});

test('per-role requirements decide which documents an employee sees and which are mandatory', function () {
    Storage::fake('local');
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $hr = makeUser($company, ['master-data.manage']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $other = employeeFor(makeUser($company, ['profile.self']), $company, 'EMP-002');

    $this->actingAs($hr);
    Livewire::test(DocumentSetup::class)->call('openModal')->set('name', 'Driving licence')->call('save');
    $licence = EmployeeDocumentType::where('name', 'Driving licence')->firstOrFail();
    $resume = EmployeeDocumentType::where('key', 'resume')->firstOrFail();

    // Everyone: résumé mandatory. Li Wei's position: driving licence mandatory too.
    Livewire::test(DocumentRequirements::class)->set("levels.{$resume->id}", 'mandatory')->call('save')->assertHasNoErrors();
    Livewire::test(DocumentRequirements::class)->call('selectScope', 'position:'.$employee->position_id)
        ->assertSet("levels.{$licence->id}", 'inherit')
        ->set("levels.{$licence->id}", 'mandatory')->call('save');
    expect(DocumentRequirement::where('scope_type', 'position')->where('scope_id', $employee->position_id)->value('requirement'))->toBe('mandatory');

    $levels = fn ($e) => EmployeeDocumentType::forEmployee($e)->mapWithKeys(fn ($r) => [$r['type']->key => $r['level']])->all();
    expect($levels($employee))->toMatchArray(['resume' => 'mandatory', 'address_proof' => 'optional', $licence->key => 'mandatory'])
        ->and($levels($other))->toHaveKey('resume')->not->toHaveKey($licence->key);

    // The employee's Documents tab shows the licence and will not save without the mandatory files.
    $this->actingAs($me);
    $c = Livewire::test(ProfileEdit::class, ['employee' => $employee])->call('setTab', 'documents')->assertSee('Driving licence')
        ->set('idType', 'NID')->set('idNumber', '123')
        ->set('idDocument', UploadedFile::fake()->create('id.pdf', 50, 'application/pdf'))
        ->call('saveAndContinue')->assertHasErrors(["attachmentFile.resume", "attachmentFile.{$licence->key}"]);
    $c->set('attachmentFile.resume', UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf'))
        ->set("attachmentFile.{$licence->key}", UploadedFile::fake()->create('licence.pdf', 50, 'application/pdf'))
        ->call('saveDraft')->assertHasNoErrors();
    expect($employee->fresh()->profile->attachments[$licence->key][0]['name'])->toBe('licence.pdf');
    $c->call('saveAndContinue')->assertHasNoErrors();
    expect($employee->fresh()->profile->isSectionSaved('documents'))->toBeTrue();
});

test('phone numbers are saved in international form with a country code', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);
    $this->actingAs($me);

    Livewire::test(ProfileEdit::class, ['employee' => $employee])
        ->set('data.personal_phone', '01712345678')->call('saveDraft')->assertHasErrors('data.personal_phone');
    Livewire::test(ProfileEdit::class, ['employee' => $employee])
        ->set('data.personal_phone', '+8801712345678')->call('saveDraft')->assertHasNoErrors();
    expect(config('countries.Bangladesh'))->toBe('880');
});

test('employees get the grouped profile menu in the sidebar', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company, ['profile.self']);
    $employee = employeeFor($me, $company);

    $this->actingAs($me)->get('/employees/'.$employee->id.'/edit')->assertOk()
        ->assertSee('Onboarding &amp; Profile', false)->assertSee('Edit my profile')->assertSee('My HR documents')->assertSee('My change requests')
        ->assertDontSee('Add employee')->assertDontSee('aria-disabled="true"', false);
    // Only menus the role may open are listed.
    $this->assertStringNotContainsString('href="'.route('employees.create').'"', $this->actingAs($me)->get('/employees/'.$employee->id.'/edit')->getContent());
});
