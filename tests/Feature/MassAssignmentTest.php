<?php

declare(strict_types=1);

use App\Models\AccessToken;
use App\Models\Folder;
use App\Models\Mention;
use App\Models\Note;
use App\Models\OAuthClient;
use App\Models\OAuthCode;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;

/*
 * Mass assignment: content may come in bulk, what decides who owns or may
 * do something is set on purpose – forceCreate and forceFill.
 */

it('keeps every model guarded', function (): void {
    foreach (glob(app_path('Models/*.php')) ?: [] as $path) {
        $class = 'App\\Models\\'.basename($path, '.php');
        /** @var Model $model */
        $model = new $class;

        expect($model->isFillable('created_at'))->toBeFalse("$class is open to mass assignment");
    }
});

it('leaves ids, owners and rights out of mass assignment', function (Model $model, string $field): void {
    expect($model->isFillable($field))->toBeFalse();
})->with([
    'note id' => [new Note, 'id'],
    'note revision' => [new Note, 'revision'],
    'folder owner' => [new Folder, 'owner_id'],
    'folder audience' => [new Folder, 'audience'],
    'file owner' => [new StoredFile, 'owner_id'],
    'key rights' => [new AccessToken, 'can_write'],
    'key hash' => [new AccessToken, 'hash'],
    'key owner' => [new AccessToken, 'user_id'],
    'client secret' => [new OAuthClient, 'secret_hash'],
    'code rights' => [new OAuthCode, 'can_write'],
    'account email' => [new User, 'email'],
]);

it('fails loudly outside production when a field is not fillable', function (): void {
    expect(fn () => (new Note)->fill(['title' => 'Plan', 'revision' => 9]))->toThrow(MassAssignmentException::class);
});

it('still takes the fields that are meant to come in bulk', function (): void {
    expect((new Mention)->fill(['title' => 'Plan', 'excerpt' => 'Text'])->title)->toBe('Plan');
});
