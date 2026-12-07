<?php

namespace Tests\Feature;

use App\Support\SampleData;
use Tests\TestCase;

/** Sample data only in *_dev (local) or *_staging (staging) databases. */
class SampleDataGuardTest extends TestCase
{
    public function test_only_dev_and_staging_databases_take_sample_data()
    {
        $this->app['env'] = 'local';
        $this->assertTrue(SampleData::allowed('pcg_core_dev'));
        $this->assertFalse(SampleData::allowed('pcg_core'));
        $this->assertFalse(SampleData::allowed('mepcom_hrmis_staging'));

        $this->app['env'] = 'staging';
        $this->assertTrue(SampleData::allowed('mepcom_hrmis_staging'));
        $this->assertTrue(SampleData::isStaging());
        $this->assertFalse(SampleData::allowed('mepcom_hrmis'));
        $this->assertFalse(SampleData::allowed('pcg_core_dev'));

        $this->app['env'] = 'production';
        $this->assertFalse(SampleData::allowed('mepcom_hrmis'));
        $this->assertFalse(SampleData::allowed('x_dev'));
        $this->app['env'] = 'testing';
    }

    public function test_the_perf_seeder_refuses_other_databases()
    {
        $this->artisan('pcg:perf-seed', ['--personnel' => 1, '--audit' => 0])->assertFailed();
    }
}
