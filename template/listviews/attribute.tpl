Listview.templates.attribute = {
    searchable: 1,                                          // rows come in id order

    // [count, link]: the link leads to the search finding them
    countCol: function(id, key) {
        return {
            id: id,
            name: LANG.fiattribute[key],
            tooltip: LANG.fiattribute[key + 'Tip'],
            type: 'text',
            width: '8%',
            hidden: true,
            compute: function(t, td) {
                var v = t[key];
                if (!v || !v[0])
                    return;

                if (v[1]) {
                    var a = $WH.ce('a');
                    a.href = v[1];
                    $WH.ae(a, $WH.ct(v[0]));
                    $WH.ae(td, a);
                }
                else
                    $WH.ae(td, $WH.ct(v[0]));
            },
            getVisibleText: function(t) {
                return t[key] && t[key][0] ? String(t[key][0]) : '';
            },
            sortFunc: function(a, b, col) {
                return ((a[key] || [0])[0]) - ((b[key] || [0])[0]);
            }
        };
    },

    getItemLink: function(t) {
        return t.link;
    },

    // [[text, url or null], ..], comma separated
    linkList: function(td, list) {
        for (var i = 0; i < list.length; ++i) {
            if (i)
                $WH.ae(td, $WH.ct(LANG.comma));

            if (list[i][1]) {
                var a = $WH.ce('a');
                a.href = list[i][1];
                $WH.ae(a, $WH.ct(list[i][0]));
                $WH.ae(td, a);
            }
            else
                $WH.ae(td, $WH.ct(list[i][0]));
        }
    },

    effectText: function(t) {
        return (t.effect || []).map(e => e[0]).join(LANG.comma);
    },

    itemModText: function(t) {
        return (t.itemMods || []).map(m => m[1] + ' (' + m[0] + ')').join(LANG.comma);
    },

    columns: [
        {
            // the enum value is what these pages are about; the debug id column shows it already when it is there
            id: 'enumid',
            name: 'ID',
            type: 'text',
            width: '5%',
            hidden: !!(g_user.debug || g_user.publicAccess),
            compute: function(t, td) {
                $WH.ae(td, $WH.ct(t.id));
            },
            getVisibleText: function(t) {
                return String(t.id);
            },
            sortFunc: function(a, b, col) {
                return a.id - b.id;
            }
        },
        {
            id: 'name',
            name: LANG.fiattribute.name,
            type: 'text',
            align: 'left',
            value: 'name',
            compute: function(t, td) {
                var a = $WH.ce('a');
                a.style.fontFamily = 'Verdana, sans-serif';
                a.href = this.getItemLink(t);
                $WH.ae(a, $WH.ct(t.name));
                $WH.ae(td, a);

                // ITEM_MOD_SPELL_HEALING_DONE / _DAMAGE_DONE: Player::_ApplyItemBonuses() skips them
                if (t.ignored) {
                    var d = $WH.ce('div');
                    d.className = 'small q0';
                    $WH.ae(d, $WH.ct(LANG.fiattribute.ignored));
                    $WH.ae(td, d);
                }
            },
            getVisibleText: function(t) {
                return t.name;
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.name, b.name);
            }
        },
        {
            id: 'mask',
            name: LANG.fiattribute.mask,
            tooltip: LANG.fiattribute.maskTip,
            type: 'text',
            width: '9%',
            hidden: true,
            compute: function(t, td) {
                var pre = $WH.ce('pre', { style: { display: 'inline', margin: '0' }}, $WH.ct(t.mask || ''));
                $WH.ae(td, pre);
            },
            getVisibleText: function(t) {
                return t.mask || '';
            },
            sortFunc: function(a, b, col) {
                return a.id - b.id;
            }
        },
        {
            id: 'itemmods',
            name: LANG.fiattribute.itemMods,
            tooltip: LANG.fiattribute.itemModsTip,
            type: 'text',
            align: 'left',
            hidden: true,
            compute: function(t, td) {
                Listview.templates.attribute.linkList(td, (t.itemMods || []).map(m => [m[1] + ' (' + m[0] + ')', '?itemmod=' + m[0]]));
            },
            getVisibleText: function(t) {
                return Listview.templates.attribute.itemModText(t);
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(Listview.templates.attribute.itemModText(a), Listview.templates.attribute.itemModText(b));
            }
        },
        {
            id: 'effect',
            name: LANG.fiattribute.effect,
            tooltip: LANG.fiattribute.effectTip,
            type: 'text',
            align: 'left',
            hidden: true,
            compute: function(t, td) {
                if (t.ignored)
                    td.className = 'q0';

                Listview.templates.attribute.linkList(td, t.effect || []);
            },
            getVisibleText: function(t) {
                return Listview.templates.attribute.effectText(t);
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(Listview.templates.attribute.effectText(a), Listview.templates.attribute.effectText(b));
            }
        }
        // the count columns are pushed below, once countCol() exists
    ]
};

Listview.templates.attribute.columns.push(
    Listview.templates.attribute.countCol('ofschool',        'ofSchool'),
    Listview.templates.attribute.countCol('auras',           'auras'),
    Listview.templates.attribute.countCol('items',           'items'),
    Listview.templates.attribute.countCol('enchantments',    'enchantments'),
    Listview.templates.attribute.countCol('weapons',         'weapons'),
    Listview.templates.attribute.countCol('powitems',        'powItems'),
    Listview.templates.attribute.countCol('powenchantments', 'powEnchantments'),
    Listview.templates.attribute.countCol('meleenpcs',       'meleeNpcs'),
    Listview.templates.attribute.countCol('resitems',        'resItems'),
    Listview.templates.attribute.countCol('resenchantments', 'resEnchantments'),
    Listview.templates.attribute.countCol('resnpcs',         'resNpcs')
);
