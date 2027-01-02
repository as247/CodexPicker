<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class SetupScriptController extends Controller
{
    /**
     * Per-config installers at /<config-id>.sh and /<config-id>.ps1.
     *
     * These serve a tiny intermediate script only. It downloads the real
     * installer (public/setup.sh or public/setup.ps1, kept as the single
     * source of truth) and runs it with the config ID from the URL passed
     * as its argument, exactly like invoking the setup URL directly with
     * that ID. Extra arguments given to the shell wrapper are forwarded,
     * so an endpoint override still works through the per-config URL:
     * `curl -fsSL <site>/<config-id>.sh | bash -s -- --api-endpoint <url>`.
     */
    public function shell(string $config): Response
    {
        $configId = strtoupper($config);

        $body = implode("\n", [
            '#!/bin/sh',
            '# CodexPicker per-config installer. Runs setup.sh with this config ID.',
            sprintf(
                "curl -fsSL %s | bash -s -- %s \"$@\"",
                escapeshellarg(url('setup.sh')),
                escapeshellarg($configId)
            ),
            '',
        ]);

        return $this->respond($body, $configId.'.sh', 'text/x-shellscript; charset=UTF-8');
    }

    public function powershell(string $config): Response
    {
        $configId = strtoupper($config);

        // The config ID only contains ULID characters (enforced by the
        // route) and the setup URL comes from our own config, so neither
        // needs escaping beyond dropping any stray double quote.
        $setupUrl = str_replace('"', '', url('setup.ps1'));

        $body = implode("\n", [
            '<#',
            'CodexPicker per-config installer. Runs setup.ps1 with this config ID.',
            '#>',
            sprintf('& ([scriptblock]::Create((irm "%s"))) \'%s\'', $setupUrl, $configId),
            '',
        ]);

        return $this->respond($body, $configId.'.ps1', 'text/plain; charset=UTF-8');
    }

    private function respond(string $body, string $filename, string $contentType): Response
    {
        return response($body, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => sprintf('inline; filename="%s"', $filename),
            // The wrapper points at setup.sh / setup.ps1, which change over
            // time, so never serve a cached copy.
            'Cache-Control' => 'no-store',
        ]);
    }
}
