<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Data dictionary and ERD generator (TOR V5 IV, database documentation). */
class DataDictionaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_tables_columns_and_diagrams_without_data()
    {
        \App\Models\OrgUnit::query()->update(['name' => 'SECRET-UNIT-NAME']);

        $this->artisan('pcg:data-dictionary', ['--stdout' => true])
            ->expectsOutputToContain('### personnel_separations')
            ->expectsOutputToContain('erDiagram')
            ->expectsOutputToContain('Table of organization or order that authorizes the position (required).')
            ->doesntExpectOutputToContain('SECRET-UNIT-NAME')
            ->assertSuccessful();
    }

    public function test_every_described_table_and_link_is_well_formed()
    {
        $meta = require database_path('data/data_dictionary.php');
        foreach ($meta['tables'] as $table => $entry) {
            $this->assertCount(2, $entry, $table);
            $this->assertIsString($entry[0]);
        }
        foreach ($meta['links'] as $link) {
            $this->assertCount(4, $link);
        }
        foreach ($meta['groups'] as $tables) {
            foreach ($tables as $t) {
                $this->assertArrayHasKey($t, $meta['tables'], "$t is in a group but has no description");
            }
        }
    }
}
