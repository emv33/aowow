Listview.templates.loottable = (function() {
// a column of a plain number, empty when 0
function numCol(id, name, width) {
    return {
        id: id,
        name: name,
        value: id,
        width: width,
        compute: function(lt, td) {
            if (!lt[id])
                return -1;

            return lt[id];
        }
    };
}

return {
    searchable: 1,                                          // rows come in entry order

    columns: [
        {
            id: 'name',
            name: LANG.name,
            type: 'text',
            align: 'left',
            value: 'name',
            compute: function(lt, td) {
                var a = $WH.ce('a');
                a.style.fontFamily = 'Verdana, sans-serif';
                a.href = this.getItemLink(lt);
                $WH.ae(a, $WH.ct(lt.name));
                $WH.ae(td, a);
            },
            getVisibleText: function(lt) {
                return lt.name;
            }
        },
        numCol('rows',       LANG.loottable_rows,    '10%'),
        numCol('items',      LANG.tab_items,         '10%'),
        numCol('references', LANG.loottable_refs,    '10%'),
        {
            id: 'owners',
            name: LANG.loottable_usedby,
            value: 'owners',
            width: '10%',
            compute: function(lt, td) {
                if (lt.owners)
                    return lt.owners;

                var s = $WH.ce('span');
                s.className = 'q0';
                $WH.ae(s, $WH.ct(LANG.loottable_unused));
                $WH.ae(td, s);
            },
            getVisibleText: function(lt) {
                return lt.owners ? String(lt.owners) : LANG.loottable_unused;
            }
        },
        {
            id: 'chance',
            name: LANG.loottable_chance,
            value: 'chance',
            width: '10%',
            compute: function(lt, td) {
                return lt.chance ? lt.chance + '%' : '-';
            }
        },
        numCol('maxcount', LANG.loottable_maxcount, '10%'),
        numCol('group',    LANG.loottable_group,    '8%')
    ],

    getItemLink: function(lt) {
        return '?loot=' + lt.kind + '.' + lt.id;
    }
}
})();
