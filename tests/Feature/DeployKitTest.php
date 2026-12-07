<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * deploy/ kit: the live site's files stay exactly as the kit ships them, and the
 * staging copy (INSTANCE=staging) never shares a name with the live one.
 * Needs bash (skipped on a PC without it).
 */
class DeployKitTest extends TestCase
{
    private function render(string $instance, string $what): string
    {
        $r = Process::path(base_path('deploy'))->env(['INSTANCE' => $instance])
            ->run(['bash', '-c', 'HERE=$PWD; . ./config.sh; . ./lib.sh; ' . $what]);
        $this->assertTrue($r->successful(), $r->errorOutput());

        return $r->output();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (PHP_OS_FAMILY === 'Windows' || !is_executable('/bin/bash')) {
            $this->markTestSkipped('bash not available');
        }
    }

    public function test_live_files_render_unchanged()
    {
        $kit = base_path('deploy');
        $this->assertSame(file_get_contents("$kit/php-fpm/mepcom-hrmis.conf"), $this->render('live', 'render php-fpm/mepcom-hrmis.conf'));
        $this->assertSame(file_get_contents("$kit/systemd/tailscaled-mepcom.service"), $this->render('live', 'render systemd/tailscaled-mepcom.service'));
        $nginx = str_replace(['@PORT@', '@BASE@'], ['8010', '/srv/mepcom-hrmis'], file_get_contents("$kit/nginx/mepcom-hrmis.conf.template"));
        $this->assertSame($nginx, $this->render('live', 'render_nginx'));
        $this->assertSame("mepcom-hrmis /srv/mepcom-hrmis mepcom_hrmis 8010 []\n", $this->render('live', 'echo "$APP $BASE $DB_NAME $PORT [$INSTANCE_ENV]"'));
    }

    public function test_staging_shares_no_name_with_live()
    {
        $vars = 'echo "$APP|$BASE|$APP_USER|$DB_NAME|$DB_USER|$PORT|$FPM_SOCK|$NGINX_CONF|$NGINX_ZONE|$FPM_CONF|$SUDOERS|$TS_UNIT|$TS_SOCK|$TS_HOSTNAME|$CRON_FILE|$SNAP_DIR"';
        $live = explode('|', trim($this->render('live', $vars)));
        $staging = explode('|', trim($this->render('staging', $vars)));
        foreach ($live as $i => $v) {
            $this->assertNotSame($v, $staging[$i]);
        }

        $fpm = $this->render('staging', 'render php-fpm/mepcom-hrmis.conf');
        $this->assertStringContainsString('open_basedir] = /srv/mepcom-hrmis-staging/', $fpm);
        $this->assertStringNotContainsString('/run/php-fpm/mepcom-hrmis.sock', $fpm);
        $nginx = $this->render('staging', 'render_nginx');
        $this->assertStringNotContainsString('zone=mepcom_hrmis_app', $nginx);
        $this->assertStringContainsString('listen 127.0.0.1:8011;', $nginx);
    }

    public function test_an_unknown_instance_stops()
    {
        $r = Process::path(base_path('deploy'))->env(['INSTANCE' => 'prod'])->run(['bash', '-c', '. ./config.sh']);
        $this->assertFalse($r->successful());
    }
}
