import test from 'node:test';
import assert from 'node:assert/strict';
import { coordinates, propertyLocationPoints } from '../../resources/js/maps.js';

test('decimal strings are converted in longitude-latitude order', () => {
    assert.deepEqual(coordinates({ latitude: '31.9539', longitude: '35.9106' }), [35.9106, 31.9539]);
});

test('missing and malformed coordinates do not create a marker', () => {
    for (const record of [null, {}, { latitude: null, longitude: 35 }, { latitude: '', longitude: '35' }, { latitude: 'invalid', longitude: 35 }, { latitude: 91, longitude: 35 }, { latitude: 31, longitude: 181 }]) {
        assert.equal(coordinates(record), null);
    }
});

test('published marker uses the exact owner-selected property point', () => {
    const location = { latitude: '31.95', longitude: '35.91', name_en: 'Amman', name_ar: 'عمان' };
    const property = { id: 42, title: 'Apartment', latitude: 31.12345, longitude: 35.12345, location };
    assert.deepEqual(propertyLocationPoints([property], 'en'), [{ coordinates: [35.12345, 31.12345], label: 'Apartment', href: '/properties/42' }]);
    assert.deepEqual(propertyLocationPoints([{ id: 43, location }], 'en'), []);
});

test('each property keeps its own marker and listing link', () => {
    const properties = [{ id: 1, latitude: 31.95, longitude: 35.91 }, { id: 2, latitude: 31.95, longitude: 35.91 }, { id: 3 }];
    assert.deepEqual(propertyLocationPoints(properties, 'ar').map(point => point.href), ['/properties/1', '/properties/2']);
});
