import test from 'node:test';
import assert from 'node:assert/strict';
import { catalogLocation, jordanPlaces, addressText, areaText } from '../../resources/js/property-location.js';
const locations = [
    { id: 1, type: 'governorate', name_en: 'Amman', name_ar: 'عمان' },
    { id: 2, type: 'area', parent_id: 1, name_en: 'Jubeiha', name_ar: 'الجبيهة' },
    { id: 3, type: 'governorate', name_en: 'Irbid', name_ar: 'إربد' },
];
test('selects a catalog area before its governorate', () => {
    assert.equal(catalogLocation([{ state: 'Amman Governorate', suburb: 'Jubeiha' }], locations).id, 2);
});
test('matches bilingual governorate names but never invents an id', () => {
    assert.equal(catalogLocation([{state:'محافظة إربد'}], locations).id, 3);
    assert.equal(catalogLocation([{state:'Unknown'}], locations), null);
});
test('rejects an inconsistent area and falls back to matched governorate', () => {
    assert.equal(catalogLocation([{state:'Irbid', suburb:'Jubeiha'}], locations).id, 3);
});
test('rejects non-Jordan and invalid features', () => {
    const feature = (countrycode, coordinates) => ({properties:{countrycode}, geometry:{coordinates}});
    const valid = feature('JO',[35.9,31.9]);
    assert.deepEqual(jordanPlaces({features:[valid,feature('PS',[35.9,31.9]),feature('JO',[0,0]),feature('JO',[])]}), [valid]);
});
test('address is composed from returned fields and never invents street numbers', () => {
    assert.equal(addressText({street:'Street',housenumber:'12',city:'Amman'}),'Street 12, Amman');
    assert.equal(addressText({city:'Amman'}),'Amman');
    assert.equal(addressText({}), '');
});

test('matches transliterated governorates and returns uncataloged district names', () => {
    const catalog = [{ id: 11, type: 'governorate', name_en: 'Zarqa', name_ar: 'الزرقاء' }];
    assert.equal(catalogLocation([{ state: 'Az Zarqa Governorate', district: 'Test district' }], catalog).id, 11);
    assert.equal(catalogLocation([{ name: 'الزرقاء' }], catalog).id, 11);
    assert.equal(areaText({type:'district', name:'Test district'}), 'Test district');
    assert.equal(addressText({district:'Test district', state:'Zarqa'}), 'Test district, Zarqa');
});
