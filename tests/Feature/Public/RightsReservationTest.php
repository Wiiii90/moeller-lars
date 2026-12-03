<?php

it('publishes a valid site-wide TDMRep document', function (): void {
    $this->get('/.well-known/tdmrep.json')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json; charset=UTF-8')
        ->assertHeader('tdm-reservation', '1')
        ->assertExactJson([['location' => '/', 'tdm-reservation' => 1]]);
});

it('does not sacrifice conventional search indexing to block training crawlers', function (): void {
    $robots = $this->get('/robots.txt')->assertOk()->getContent();

    foreach (['GPTBot', 'Google-Extended', 'ClaudeBot', 'CCBot'] as $agent) {
        expect($robots)->toContain("User-agent: {$agent}\nDisallow: /");
    }
    expect($robots)->toContain("User-agent: *\nAllow: /\nDisallow: /admin")
        ->toContain('Disallow: /preview')
        ->not->toContain('User-agent: Googlebot')
        ->not->toContain('User-agent: OAI-SearchBot');
});
