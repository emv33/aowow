Listview.templates.form = {
    searchable: 1,                                          // rows come in form id order

    // compute() runs with the listview as `this`, not the column, so the texts it shares with getVisibleText() live here
    kindText: function(t) {
        return t.stance ? LANG.fiform.stance : LANG.fiform.shapeshift;
    },

    speedText: function(t) {
        return t.attackTime ? $WH.sprintf(LANG.fiform.seconds, t.attackTime / 1000) : LANG.fiform.weaponSpeed;
    },

    // [count, spellId]: one spell is named with its icon, more are counted
    spellText: function(v) {
        if (!v || !v[0])
            return '';

        if (v[0] == 1 && g_spells[v[1]])
            return g_spells[v[1]]['name_' + Locale.getName()] || ('#' + v[1]);

        return v[0] + ' ' + LANG.types[6][v[0] == 1 ? 1 : 3];
    },

    spellCol: function(id, key, width) {
        return {
            id: id,
            name: LANG.fiform[key],
            tooltip: LANG.fiform[key + 'Tip'],
            type: 'text',
            width: width,
            align: 'left',
            compute: function(t, td) {
                var v = t[key];
                if (!v || !v[0])
                    return;

                if (v[0] == 1) {
                    td.style.whiteSpace = 'nowrap';
                    $WH.ae(td, g_spells.createIcon(v[1], 0));

                    var a = $WH.ce('a');
                    a.href = '?spell=' + v[1];
                    a.style.marginLeft = '4px';
                    a.style.verticalAlign = 'middle';
                    $WH.ae(a, $WH.ct(Listview.templates.form.spellText(v)));
                    $WH.ae(td, a);
                }
                else
                    $WH.ae(td, $WH.ct(Listview.templates.form.spellText(v)));
            },
            getVisibleText: function(t) {
                return Listview.templates.form.spellText(t[key]);
            },
            sortFunc: function(a, b, col) {
                return ((a[key] || [0])[0]) - ((b[key] || [0])[0]);
            }
        };
    },

    columns: [
        {
            id: 'name',
            name: LANG.fiform.name,
            type: 'text',
            align: 'left',
            span: 2,
            value: 'name',
            compute: function(t, td, tr) {
                var i = $WH.ce('td');
                i.style.width = '1px';
                i.style.padding = '0';
                i.style.borderRight = 'none';

                if (t.icon)
                    $WH.ae(i, Icon.create(t.icon, 0, null, this.getItemLink(t)));

                $WH.ae(tr, i);
                td.style.borderLeft = 'none';

                var a = $WH.ce('a');
                a.style.fontFamily = 'Verdana, sans-serif';
                a.href = this.getItemLink(t);
                $WH.ae(a, $WH.ct(t.name));
                $WH.ae(td, a);

                // flag 0x400: nothing but the spells naming the form can be cast in it
                if (t.onlyFormSpells) {
                    var d = $WH.ce('div');
                    d.className = 'small q0';
                    $WH.ae(d, $WH.ct(LANG.fiform.onlyFormSpells));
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
            id: 'kind',
            name: LANG.fiform.kind,
            type: 'text',
            width: '9%',
            compute: function(t, td) {
                $WH.ae(td, $WH.ct(Listview.templates.form.kindText(t)));
            },
            getVisibleText: function(t) {
                return Listview.templates.form.kindText(t);
            },
            sortFunc: function(a, b, col) {
                return (a.stance || 0) - (b.stance || 0);
            }
        },
        {
            id: 'classes',
            name: LANG.classes,
            type: 'text',
            width: '9%',
            compute: function(t, td) {
                if (!t.reqclass)
                    return;

                var classes = Listview.funcBox.assocBinFlags(t.reqclass, g_chr_classes),
                    d       = $WH.ce('div');

                d.style.width = (26 * classes.length) + 'px';
                d.style.margin = '0 auto';

                for (var i = 0; i < classes.length; ++i) {
                    var icon = Icon.create('class_' + g_file_classes[classes[i]], 0, null, '?class=' + classes[i]);
                    icon.style.cssFloat = icon.style.styleFloat = 'left';
                    g_addTooltip(icon, g_chr_classes[classes[i]], 'c' + classes[i]);
                    $WH.ae(d, icon);
                }

                $WH.ae(td, d);
            },
            getVisibleText: function(t) {
                if (!t.reqclass)
                    return '';

                return Listview.funcBox.assocBinFlags(t.reqclass, g_chr_classes).map(c => g_chr_classes[c]).join(LANG.comma);
            },
            sortFunc: function(a, b, col) {
                return Listview.funcBox.assocArrCmp(Listview.funcBox.assocBinFlags(a.reqclass || 0, g_chr_classes), Listview.funcBox.assocBinFlags(b.reqclass || 0, g_chr_classes), g_chr_classes);
            }
        },
        {
            id: 'power',
            name: LANG.fiform.power,
            type: 'text',
            width: '7%',
            compute: function(t, td) {
                $WH.ae(td, $WH.ct(t.power || ''));
            },
            getVisibleText: function(t) {
                return t.power || '';
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.power || '', b.power || '');
            }
        },
        {
            id: 'attacktime',
            name: LANG.fiform.attackSpeed,
            type: 'text',
            width: '8%',
            compute: function(t, td) {
                if (!t.attackTime)
                    td.className = 'q0';

                $WH.ae(td, $WH.ct(Listview.templates.form.speedText(t)));
            },
            getVisibleText: function(t) {
                return Listview.templates.form.speedText(t);
            },
            sortFunc: function(a, b, col) {
                return (a.attackTime || 0) - (b.attackTime || 0);
            }
        },
        {
            id: 'creaturetype',
            name: LANG.fiform.creatureType,
            type: 'text',
            width: '8%',
            compute: function(t, td) {
                $WH.ae(td, $WH.ct(t.creatureType || ''));
            },
            getVisibleText: function(t) {
                return t.creatureType || '';
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.creatureType || '', b.creatureType || '');
            }
        }
        // the spell columns are pushed below, once spellCol() exists
    ],

    getItemLink: function(t) {
        return '?form=' + t.id;
    }
}

Listview.templates.form.columns.push(
    Listview.templates.form.spellCol('appliedby',  'appliedBy',  '12%'),
    Listview.templates.form.spellCol('abilities',  'abilities',  '9%'),
    Listview.templates.form.spellCol('requires',   'requires',   '9%'),
    Listview.templates.form.spellCol('alsousable', 'alsoUsable', '9%'),
    Listview.templates.form.spellCol('passives',   'passives',   '9%'),
    Listview.templates.form.spellCol('notusable',  'notUsable',  '9%')
);
