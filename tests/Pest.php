<?php

uses(HazemHammad\PostmanClone\Tests\TestCase::class)
    ->in('Feature', 'Unit');

uses()
    ->beforeEach(function () {
        config()->set('postman-clone.access.enabled_environments', [app()->environment()]);
    })
    ->in('Feature');
