<?php

namespace Tests\Feature;

use Tests\TestCase;

class SetupScriptRouteTest extends TestCase
{
    private string $configId = '01MB950GFYQ5YE07S3Z3VRTYEQ';

    public function test_shell_url_serves_wrapper_that_runs_setup_sh_with_config_id(): void
    {
        $response = $this->get('/'.$this->configId.'.sh');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/x-shellscript; charset=UTF-8');
        $response->assertSee('curl -fsSL '.escapeshellarg(url('setup.sh')).' | bash -s -- '.escapeshellarg($this->configId), false);
        // The per-config URL serves only the intermediate script. The real
        // installer stays in public/setup.sh and must not be copied here.
        $response->assertDontSee('SCRIPT_VERSION', false);
        $response->assertDontSee('EMBEDDED_CONFIG_ID', false);
    }

    public function test_powershell_url_serves_wrapper_that_runs_setup_ps1_with_config_id(): void
    {
        $response = $this->get('/'.$this->configId.'.ps1');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $response->assertSee('& ([scriptblock]::Create((irm "'.url('setup.ps1').'"))) \''.$this->configId.'\'', false);
        $response->assertDontSee('$SCRIPT_VERSION', false);
        $response->assertDontSee('EMBEDDED_CONFIG_ID', false);
    }

    public function test_lowercase_config_id_is_normalized_to_uppercase(): void
    {
        $this->get('/'.strtolower($this->configId).'.sh')
            ->assertOk()
            ->assertSee(escapeshellarg($this->configId), false)
            ->assertDontSee(escapeshellarg(strtolower($this->configId)), false);

        $this->get('/'.strtolower($this->configId).'.ps1')
            ->assertOk()
            ->assertSee('\''.$this->configId.'\'', false);
    }

    public function test_well_formed_but_unknown_config_id_still_serves_the_wrapper(): void
    {
        // The wrapper runs setup.sh / setup.ps1, which fetch the config API
        // themselves and can offer a restore from backup when the config is
        // gone, so the URL must not 404 here.
        $this->get('/01'.str_repeat('A', 24).'.sh')->assertOk();
        $this->get('/01'.str_repeat('A', 24).'.ps1')->assertOk();
    }

    public function test_non_ulid_config_id_is_not_a_setup_url(): void
    {
        $this->get('/not-a-config.sh')->assertNotFound();
        $this->get('/not-a-config.ps1')->assertNotFound();
        // Characters outside Crockford base32 (I, L, O, U) are not ULIDs.
        $this->get('/01MB950GFYQ5YE07S3Z3VRTYEI.sh')->assertNotFound();
        $this->get('/01MB950GFYQ5YE07S3Z3VRTYEQ.shx')->assertNotFound();
    }
}
