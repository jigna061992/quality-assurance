<?php

/*
|--------------------------------------------------------------------------
| Units of measure
|--------------------------------------------------------------------------
|
| Two units can be converted into each other only when they share a dimension.
| The factor states how many of the dimension's smallest unit make up one of
| this unit. Factors are strings so they never pass through a float.
|
*/

return [
    'piece' => ['dimension' => 'count', 'factor' => '1'],
    'packet' => ['dimension' => 'packet', 'factor' => '1', 'is_counted' => true],
    'strip' => ['dimension' => 'strip', 'factor' => '1', 'is_counted' => true],
    'g' => ['dimension' => 'mass', 'factor' => '1'],
    'kg' => ['dimension' => 'mass', 'factor' => '1000'],
    'tonne' => ['dimension' => 'mass', 'factor' => '1000000'],
    'mm' => ['dimension' => 'length', 'factor' => '1'],
    'cm' => ['dimension' => 'length', 'factor' => '10'],
    'm' => ['dimension' => 'length', 'factor' => '1000'],
    'ml' => ['dimension' => 'volume', 'factor' => '1'],
    'litre' => ['dimension' => 'volume', 'factor' => '1000'],
];
