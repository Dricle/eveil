<?php

afterEach(fn () => config()->set('eveil.edition', 'self'));

it('shows a comparison page on the hosted edition', function () {
    config()->set('eveil.edition', 'cloud');

    $this->get('/compare/instantly-vs-smartlead')
        ->assertOk()
        ->assertSee('Instantly vs Smartlead')
        ->assertSee('If neither fits: Eveil')
        ->assertSee('https://www.smartlead.ai/pricing');
});

it('answers a comparison nobody wrote with a 404', function () {
    config()->set('eveil.edition', 'cloud');

    $this->get('/compare/apollo-vs-zoominfo')->assertNotFound();
});

it('does not turn the address into any other view name', function () {
    config()->set('eveil.edition', 'cloud');

    $this->get('/compare/home')->assertNotFound();
    $this->get('/compare/..-vs-home')->assertNotFound();
});

it('sends a self-hosted visitor to the application', function () {
    $this->get('/compare/instantly-vs-smartlead')->assertRedirect('/app');
});
