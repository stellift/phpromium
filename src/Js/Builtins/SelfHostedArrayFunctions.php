<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Engine;
use Phpromium\Js\Jit\TierManager;
use Phpromium\Js\Runtime\ScriptFunction;

final class SelfHostedArrayFunctions
{
    private const SOURCE = <<<'JS'
        (function (library) {
          'use strict';

          library.forEach = function forEach(callback) {
            const length = this.length;
            for (let index = 0; index < length; index++) {
              const item = this[index];
              if (item !== undefined || index in this) {
                callback(item, index, this);
              }
            }
          };

          library.map = function map(callback) {
            const length = this.length;
            const results = [];
            for (let index = 0; index < length; index++) {
              const item = this[index];
              if (item !== undefined || index in this) {
                results[index] = callback(item, index, this);
              } else {
                results.length = index + 1;
              }
            }
            return results;
          };

          library.mapItems = function mapItems(callback) {
            const length = this.length;
            const results = [];
            for (let index = 0; index < length; index++) {
              results[index] = callback(this[index], index);
            }
            return results;
          };

          library.filter = function filter(callback) {
            const length = this.length;
            const kept = [];
            let count = 0;
            for (let index = 0; index < length; index++) {
              const item = this[index];
              if ((item !== undefined || index in this) && callback(item, index, this)) {
                kept[count++] = item;
              }
            }
            return kept;
          };

          library.some = function some(callback) {
            const length = this.length;
            for (let index = 0; index < length; index++) {
              const item = this[index];
              if ((item !== undefined || index in this) && callback(item, index, this)) {
                return true;
              }
            }
            return false;
          };

          library.every = function every(callback) {
            const length = this.length;
            for (let index = 0; index < length; index++) {
              const item = this[index];
              if ((item !== undefined || index in this) && !callback(item, index, this)) {
                return false;
              }
            }
            return true;
          };

          library.find = function find(callback) {
            const length = this.length;
            for (let index = 0; index < length; index++) {
              const item = this[index];
              if (callback(item, index, this)) {
                return item;
              }
            }
          };

          library.findIndex = function findIndex(callback) {
            const length = this.length;
            for (let index = 0; index < length; index++) {
              if (callback(this[index], index, this)) {
                return index;
              }
            }
            return -1;
          };

          library.reduce = function reduce(callback, initial) {
            const length = this.length;
            let hasResult = arguments.length > 1;
            let result = initial;
            for (let index = 0; index < length; index++) {
              const item = this[index];
              if (item !== undefined || index in this) {
                result = hasResult ? callback(result, item, index, this) : item;
                hasResult = true;
              }
            }
            if (!hasResult) {
              throw new TypeError('Reduce of empty array with no initial value');
            }
            return result;
          };

          library.sort = function sort(compare) {
            const length = this.length;
            let source = [];
            let target = [];
            let count = 0;
            let holes = 0;
            for (let index = 0; index < length; index++) {
              const item = this[index];
              if (item !== undefined) {
                source[count++] = item;
              } else if (!(index in this)) {
                holes++;
              }
            }
            const run = count < 64 ? 64 : 32;
            for (let start = 0; start < count; start += run) {
              const end = start + run < count ? start + run : count;
              let sorted = start + 1;
              if (sorted < end) {
                const isDescending = compare(source[sorted], source[start]) < 0;
                sorted++;
                while (sorted < end && compare(source[sorted], source[sorted - 1]) < 0 === isDescending) {
                  sorted++;
                }
                for (let low = start, high = sorted - 1; isDescending && low < high; low++, high--) {
                  const item = source[low];
                  source[low] = source[high];
                  source[high] = item;
                }
              }
              for (; sorted < end; sorted++) {
                const item = source[sorted];
                let low = start;
                let high = sorted;
                while (low < high) {
                  const middle = low + (high - low >> 1);
                  if (compare(item, source[middle]) < 0) {
                    high = middle;
                  } else {
                    low = middle + 1;
                  }
                }
                for (let index = sorted; index > low; index--) {
                  source[index] = source[index - 1];
                }
                source[low] = item;
              }
            }
            for (let width = run; width < count; width *= 2) {
              for (let start = 0; start < count; start += 2 * width) {
                const middle = start + width < count ? start + width : count;
                const end = middle + width < count ? middle + width : count;
                let left = start;
                let right = middle;
                for (let index = start; index < end; index++) {
                  const takesLeft = left < middle && (right >= end || !(compare(source[right], source[left]) < 0));
                  target[index] = takesLeft ? source[left++] : source[right++];
                }
              }
              [source, target] = [target, source];
            }
            for (let index = 0; index < count; index++) {
              this[index] = source[index];
            }
            for (let index = count; index < length - holes; index++) {
              this[index] = undefined;
            }
            for (let index = length - holes; index < length; index++) {
              delete this[index];
            }
            return this;
          };
        })(this);
        JS;

    /** @return array<string,ScriptFunction> */
    public static function load(Engine $engine): array
    {
        $library = $engine->newObject();
        $engine->compile(self::SOURCE)->call($library, []);
        foreach ($library->properties as $function) {
            $function->code->literal->ensureParsed();
            $function->code->hotness = TierManager::HOT;
        }

        return $library->properties;
    }
}
