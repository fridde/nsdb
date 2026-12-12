<?php

namespace App\Tests\Utils;

use App\Utils\ExtendedCollection;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;

class ExtendedCollectionTest extends TestCase
{
    public function testCreateAcceptsArraysCollectionsAndNull(): void
    {
        $this->assertSame([], ExtendedCollection::create()->toArray());
        $this->assertSame([1, 2], ExtendedCollection::create([1, 2])->toArray());
        $this->assertSame([1, 2], ExtendedCollection::create(new ArrayCollection([1, 2]))->toArray());
        $this->assertSame([1, 2], ExtendedCollection::create(ExtendedCollection::create([1, 2]))->toArray());
    }

    public function testFromJsonStringDefaultsToAnEmptyCollection(): void
    {
        $this->assertSame([], ExtendedCollection::fromJsonString()->toArray());
        $this->assertSame(['a' => 1, 'b' => 2], ExtendedCollection::fromJsonString('{"a":1,"b":2}')->toArray());
        $this->assertSame([1, 2, 3], ExtendedCollection::fromJsonString('[1,2,3]')->toArray());
    }

    public function testCollapseFlattensOneLevelOfArraysAndCollections(): void
    {
        $collection = ExtendedCollection::create([
            [1, 2],
            ExtendedCollection::create([3]),
            4,
        ]);

        $this->assertSame([1, 2, 3, 4], $collection->collapse()->toArray());
    }

    public function testCollapseFlattensOnlyOneLevel(): void
    {
        $collection = ExtendedCollection::create([[[1]], [2]]);

        $this->assertSame([[1], 2], $collection->collapse()->toArray());
    }

    public function testAttachMergesBothCollectionsIntoANewOne(): void
    {
        $first = ExtendedCollection::create([1, 2]);
        $second = ExtendedCollection::create([3]);

        $merged = $first->attach($second);

        $this->assertSame([1, 2, 3], $merged->toArray());
        $this->assertSame([1, 2], $first->toArray());
    }

    public function testAttachToExtendsANestedCollection(): void
    {
        $collection = ExtendedCollection::create(['a' => ExtendedCollection::create([1])]);

        $collection->attachTo('a', ExtendedCollection::create([2, 3]));

        $this->assertSame([1, 2, 3], $collection->get('a')->toArray());
    }

    public function testAttachToThrowsForANonCollectionValue(): void
    {
        $collection = ExtendedCollection::create(['a' => [1]]);

        $this->expectException(\TypeError::class);

        $collection->attachTo('a', ExtendedCollection::create([2]));
    }

    public function testAttachArrayAppendsAnArray(): void
    {
        $collection = ExtendedCollection::create([1]);

        $attached = $collection->attachArray([2, 3])->attachArray()->attachArray();

        $this->assertSame([1, 2, 3], $attached->toArray());
        $this->assertSame([1], $collection->toArray());
    }

    public function testFirstReturnsNullInsteadOfFalse(): void
    {
        $this->assertNull(ExtendedCollection::create()->first());
        $this->assertSame(0, ExtendedCollection::create([0, 1])->first());
        $this->assertSame('a', ExtendedCollection::create(['a'])->first());
    }

    public function testRemoveNullDropsOnlyNullValues(): void
    {
        $collection = ExtendedCollection::create([null, 0, false, '', null, 'x']);

        $this->assertSame([0, false, '', 'x'], $collection->removeNull()->getValues());
    }

    public function testUniqueUsesRegularComparison(): void
    {
        $collection = ExtendedCollection::create(['a', 'a', 'b', 'b', 'c']);

        $this->assertSame(['a', 'b', 'c'], $collection->unique()->getValues());
    }

    public function testReverseKeepsValues(): void
    {
        $this->assertSame([3, 2, 1], ExtendedCollection::create([1, 2, 3])->reverse()->toArray());
    }

    public function testIsNotEmpty(): void
    {
        $this->assertFalse(ExtendedCollection::create()->isNotEmpty());
        $this->assertTrue(ExtendedCollection::create([0])->isNotEmpty());
    }

    public function testDoesNotContain(): void
    {
        $collection = ExtendedCollection::create([1, 2]);

        $this->assertTrue($collection->doesNotContain(3));
        $this->assertFalse($collection->doesNotContain(2));
    }

    public function testGetAsCollectionCastsTheValue(): void
    {
        $collection = ExtendedCollection::create(['a' => [1, 2], 'b' => 3, 'c' => null]);

        $this->assertSame([1, 2], $collection->getAsCollection('a')->toArray());
        $this->assertSame([3], $collection->getAsCollection('b')->toArray());
        $this->assertSame([], $collection->getAsCollection('c')->toArray());
    }

    public function testImplode(): void
    {
        $this->assertSame('1,2,3', ExtendedCollection::create([1, 2, 3])->implode());
        $this->assertSame('1-2-3', ExtendedCollection::create([1, 2, 3])->implode('-'));
    }

    public function testWithKeyUsesACallable(): void
    {
        $collection = ExtendedCollection::create([
            ['id' => 7, 'name' => 'seven'],
            ['id' => 8, 'name' => 'eight'],
        ]);

        $keyed = $collection->withKey(fn(array $item) => $item['id']);

        $this->assertSame([7, 8], array_keys($keyed->toArray()));
        $this->assertSame('eight', $keyed->get(8)['name']);
    }

    public function testWithKeyUsesAStringIndex(): void
    {
        $collection = ExtendedCollection::create([
            ['id' => 7, 'name' => 'seven'],
            ['id' => 8, 'name' => 'eight'],
        ]);

        $keyed = $collection->withKey('id');

        $this->assertSame([7, 8], array_keys($keyed->toArray()));
    }

    public function testSearchIsStrict(): void
    {
        $collection = ExtendedCollection::create([1, 2, '3']);

        $this->assertSame(0, $collection->search(1));
        $this->assertSame(2, $collection->search('3'));
        $this->assertNull($collection->search('1'));
        $this->assertNull($collection->search(3));
    }

    public function testSearchAllReturnsAllStrictMatches(): void
    {
        $collection = ExtendedCollection::create([1, '1', 1, 2]);

        $this->assertSame([0, 2], $collection->searchAll(1)->toArray());
        $this->assertSame([1], $collection->searchAll('1')->toArray());
    }

    public function testSortByFunction(): void
    {
        $collection = ExtendedCollection::create([3, 1, 2]);

        $sorted = $collection->sortByFunction(fn(int $a, int $b) => $a <=> $b);

        $this->assertSame([1, 2, 3], $sorted->toArray());
    }

    public function testWalkReturnsAWalkedCopy(): void
    {
        $collection = ExtendedCollection::create([1, 2, 3]);

        $walked = $collection->walk(function (int &$value) {
            $value *= 10;
        });

        $this->assertSame([10, 20, 30], $walked->toArray());
        $this->assertSame([1, 2, 3], $collection->toArray());
    }
}
