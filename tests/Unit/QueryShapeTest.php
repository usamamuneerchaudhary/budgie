<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Budgie\Support\QueryShape;

it('treats queries that only differ by their values as the same shape', function () {
    expect(QueryShape::of('select * from "users" where "id" = ? limit 1'))
        ->toBe(QueryShape::of('SELECT *   FROM "users" WHERE "id" = ?   LIMIT 1'))
        ->and(QueryShape::of("select * from users where email = 'a@b.test'"))
        ->toBe(QueryShape::of("select * from users where email = 'c@d.test'"))
        ->and(QueryShape::of('select * from users where id = 12'))
        ->toBe(QueryShape::of('select * from users where id = 98765'));
});

it('collapses in-lists and multi-row inserts', function () {
    expect(QueryShape::of('select * from posts where id in (?, ?, ?)'))
        ->toBe(QueryShape::of('select * from posts where id in (?)'))
        ->and(QueryShape::of('insert into tags (name) values (?), (?), (?)'))
        ->toBe(QueryShape::of('insert into tags (name) values (?)'));
});

it('keeps different queries apart', function () {
    expect(QueryShape::of('select * from users where id = ?'))
        ->not->toBe(QueryShape::of('select * from posts where id = ?'))
        ->and(QueryShape::of('select * from "table1" where id = ?'))
        ->not->toBe(QueryShape::of('select * from "table2" where id = ?'));
});

it('keeps the shape of statements with very long literals and lists', function () {
    expect(QueryShape::of("insert into pages (body) values ('".str_repeat("it''s long ", 20000)."')"))
        ->toBe('insert into pages (body) values (?)')
        ->and(QueryShape::of('select * from posts where id in ('.implode(', ', array_fill(0, 50000, '?')).')'))
        ->toBe('select * from posts where id in (?)');
});
