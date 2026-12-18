Listview.templates.itemsubclass = (function() {
// [[spellId, name, icon], ..]: each with its icon, one per line
function skillList(td, list) {
    for (var i = 0; i < list.length; i++) {
        var d = $WH.ce('div');
        d.style.clear = 'left';
        d.style.padding = '1px 0';

        var icon = Icon.create(list[i][2], 0, null, '?spell=' + list[i][0]);
        icon.style.cssFloat = icon.style.styleFloat = 'left';
        $WH.ae(d, icon);

        var a = $WH.ce('a');
        a.href = '?spell=' + list[i][0];
        a.style.lineHeight = '26px';
        a.style.paddingLeft = '4px';
        $WH.ae(a, $WH.ct(list[i][1]));
        $WH.ae(d, a);

        $WH.ae(td, d);
    }
}

// [classId, ..]: their icons in a row, named in the tooltip, as itemsets show the classes
function classIcons(td, list) {
    var d = $WH.ce('div');
    d.style.width = (26 * list.length) + 'px';
    d.style.margin = '0 auto';

    for (var i = 0; i < list.length; i++) {
        var icon = Icon.create('class_' + g_file_classes[list[i]], 0, null, '?class=' + list[i]);
        icon.style.cssFloat = icon.style.styleFloat = 'left';
        g_addTooltip(icon, g_chr_classes[list[i]], 'c' + list[i]);
        $WH.ae(d, icon);
    }

    $WH.ae(td, d);
}

function skillText(list) {
    return list.map(function(x) { return x[1]; }).join(' ');
}

function classText(list) {
    return list.map(function(x) { return g_chr_classes[x]; }).join(' ');
}

return {
    searchable: 1,                                          // rows come in class / subclass order

    columns: [
        {
            id: 'name',
            name: LANG.name,
            type: 'text',
            align: 'left',
            value: 'name',
            compute: function(isc, td) {
                var a = $WH.ce('a');
                a.style.fontFamily = 'Verdana, sans-serif';
                a.href = this.getItemLink(isc);
                $WH.ae(a, $WH.ct(isc.name));
                $WH.ae(td, a);
            },
            getVisibleText: function(isc) {
                return isc.name;
            }
        },
        {
            id: 'itemclass',
            name: LANG.itemsubclass_class,
            type: 'text',
            width: '15%',
            compute: function(isc, td) {
                var a = $WH.ce('a');
                a.href = '?items=' + isc.itemClass;
                $WH.ae(a, $WH.ct(isc.className));
                $WH.ae(td, a);
            },
            getVisibleText: function(isc) {
                return isc.className;
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.itemClass, b.itemClass) || $WH.strcmp(a.subClass, b.subClass);
            }
        },
        {
            id: 'skill',
            name: LANG.itemsubclass_skill,
            type: 'text',
            align: 'left',
            width: '20%',
            compute: function(isc, td) {
                if (!isc.skills.length)
                    return -1;

                skillList(td, isc.skills);
            },
            getVisibleText: function(isc) {
                return skillText(isc.skills);
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(skillText(a.skills), skillText(b.skills));
            }
        },
        {
            id: 'classes',
            name: LANG.tab_classes,
            type: 'text',
            width: '30%',
            compute: function(isc, td) {
                if (!isc.classes.length)
                    return -1;

                classIcons(td, isc.classes);
            },
            getVisibleText: function(isc) {
                return classText(isc.classes);
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.classes.length, b.classes.length) || $WH.strcmp(classText(a.classes), classText(b.classes));
            }
        },
        {
            id: 'items',
            name: LANG.tab_items,
            value: 'items',
            width: '10%',
            compute: function(isc, td) {
                if (!isc.items)
                    return -1;

                var a = $WH.ce('a');
                a.href = '?items=' + isc.itemClass + '.' + isc.subClass;
                $WH.ae(a, $WH.ct(isc.items));
                $WH.ae(td, a);
            }
        }
    ],

    getItemLink: function(isc) {
        return '?itemsubclass=' + isc.itemClass + '.' + isc.subClass;
    }
}
})();
