<?php

/*
 * resources/css/app.css imports vendor/livewire/flux/dist/flux.css and scans
 * vendor/ through @source directives. The Vite build therefore cannot succeed
 * inside a stage that only has package.json and resources/, which is exactly
 * how the image build failed before: every vendor reference is an input the
 * assets stage must provide.
 */

test('the assets stage copies vendor for every stylesheet reference into vendor', function () {
    $root = dirname(__DIR__, 3);

    $dockerfile = file_get_contents($root.'/docker/php/Dockerfile');
    expect($dockerfile)->not->toBeFalse();

    preg_match('/^FROM node:.*?^FROM\s/mis', $dockerfile, $stage);
    $assetsStage = $stage[0] ?? '';
    expect($assetsStage)->not->toBeEmpty('the assets stage must be found in the Dockerfile');

    $css = file_get_contents($root.'/resources/css/app.css');
    preg_match_all("/@(?:import|source)\\s+'([^']+)'/", $css, $matches);

    $vendorReferences = array_values(array_filter(
        $matches[1] ?? [],
        fn (string $reference) => str_contains($reference, 'vendor/'),
    ));

    expect($vendorReferences)->not->toBeEmpty('the stylesheet must reference vendor assets');

    foreach ($vendorReferences as $reference) {
        expect($assetsStage)->toMatch(
            '/^COPY\s+[^\n]*\bvendor\b[^\n]*\n/mi',
            "the assets stage must copy vendor/ for {$reference}",
        );
    }
});

test('the assets stage copies every entry point declared by vite', function () {
    $root = dirname(__DIR__, 3);

    $dockerfile = file_get_contents($root.'/docker/php/Dockerfile');
    preg_match('/^FROM node:.*?^FROM\s/mis', $dockerfile, $stage);
    $assetsStage = $stage[0] ?? '';

    preg_match_all("/'((?:resources|public)\/[^']+)'/", (string) file_get_contents($root.'/vite.config.js'), $matches);
    $directories = array_unique(array_map(
        fn (string $path) => str_contains($path, '/') ? explode('/', $path)[0] : $path,
        $matches[1] ?? [],
    ));

    foreach ($directories as $directory) {
        expect($assetsStage)->toMatch("/^COPY\\s+[^\\n]*\\b{$directory}\\b/mi");
    }
});
