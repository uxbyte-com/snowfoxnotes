<?php

declare(strict_types=1);

use App\Support\AppIcons;

/*
 * Lists the server and the browser both keep – they must not drift apart.
 */

it('has the images for every app icon colour and a manifest only for those', function (): void {
    $colors = AppIcons::ids();

    expect($colors)->not->toBeEmpty();
    $this->get(route('manifest', 'bogus'))->assertNotFound();
    foreach ($colors as $color) {
        $this->get(route('manifest', $color))->assertOk();
        foreach (['icon-192', 'icon-512', 'icon-maskable-512'] as $image) {
            expect(public_path("{$image}-{$color}.png"))->toBeFile();
        }
    }
});

it('redirects the old file address and reports its version', function (): void {
    $this->signIn();

    $this->get('dateien/at_1234')->assertMovedPermanently()->assertRedirect(route('files.show', 'at_1234'));
    $this->getJson(route('version'))->assertOk()->assertJsonStructure(['version']);
});
