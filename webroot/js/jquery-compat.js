/**
 * Restores jQuery APIs that were removed in jQuery 4 but are still used by
 * blueimp-file-upload (unmaintained, last release 10.32.0).
 * Can be removed once blueimp-file-upload is replaced.
 */
(function ($) {
    'use strict';
    if (typeof $.isArray !== 'function') {
        $.isArray = Array.isArray;
    }
    if (typeof $.type !== 'function') {
        var class2type = {};
        'Boolean Number String Function Array Date RegExp Object Error Symbol BigInt'.split(' ').forEach(function (name) {
            class2type['[object ' + name + ']'] = name.toLowerCase();
        });
        $.type = function (obj) {
            if (obj == null) {
                return obj + '';
            }
            return typeof obj === 'object' || typeof obj === 'function'
                ? class2type[Object.prototype.toString.call(obj)] || 'object'
                : typeof obj;
        };
    }
})(jQuery);
