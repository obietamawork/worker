<?php

namespace Tests\Concerns;

trait ReadsProfileFixtures
{
    protected function fixtureDir(): string
    {
        return dirname(__DIR__).'/Fixtures/profil';
    }

    protected function fixture(string $name): string
    {
        return file_get_contents($this->fixtureDir().'/'.$name);
    }
}
