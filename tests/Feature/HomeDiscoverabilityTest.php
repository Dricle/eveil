<?php

afterEach(fn () => config()->set('eveil.edition', 'self'));

it('describes the product to search engines on the homepage', function () {
    config()->set('eveil.edition', 'cloud');

    $html = $this->get('/')->assertOk()->getContent();

    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);
    $data = json_decode($matches[1] ?? '', true);

    expect($data['@context'] ?? null)->toBe('https://schema.org')
        ->and(array_column($data['@graph'], '@type'))->toBe(['Organization', 'WebSite', 'SoftwareApplication']);
});

it('serves llms.txt as plain text', function () {
    config()->set('eveil.edition', 'cloud');

    $response = $this->get('/llms.txt')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/plain')
        ->and($response->getContent())->toStartWith('# Eveil')
        ->toContain('[Pricing]('.route('pricing').')');
});

it('has no llms.txt on a self-hosted instance', function () {
    $this->get('/llms.txt')->assertNotFound();
});
