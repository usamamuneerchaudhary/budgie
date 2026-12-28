<?php

declare(strict_types=1);

use Livewire\Livewire;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\PostActions;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\PostList;

beforeEach(function () {
    $this->seedPosts(5);
});

it('enforces a component budget on the initial render', function () {
    Livewire::test(PostList::class, ['eager' => false]);
})->throws(BudgetExceededException::class, 'Livewire component ['.PostList::class.'] went over budget');

it('lets a component within budget render', function () {
    Livewire::test(PostList::class, ['eager' => true])->assertSee('5 authors');
});

it('enforces a component budget on later roundtrips', function () {
    Livewire::test(PostList::class, ['eager' => true])->set('eager', false);
})->throws(BudgetExceededException::class, 'duplicates: 4 / 0');

it('enforces a budget on a single action', function () {
    Livewire::test(PostActions::class)->call('loadLazily');
})->throws(BudgetExceededException::class, 'Livewire action [PostActions::loadLazily()] went over budget');

it('lets an action within budget run', function () {
    Livewire::test(PostActions::class)->call('loadEagerly')->assertSet('count', 5);
});

it('ignores actions without a budget', function () {
    Livewire::test(PostActions::class)->call('loadAnything')->assertSet('count', 5);
});

it('applies the livewire config default to components without an attribute', function () {
    config()->set('budgie.defaults.livewire', ['queries' => 1]);

    Livewire::test(PostActions::class)->call('loadAnything');
})->throws(BudgetExceededException::class, PostActions::class);
