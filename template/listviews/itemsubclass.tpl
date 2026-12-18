Listview.templates.itemsubclass = (function() {
// [[id, name], ..] as links to ?<page>=id, comma separated
function linkList(td, list, page) {
    for (var i = 0; i < list.length; i++) {
        if (i)
            $WH.ae(td, $WH.ct(LANG.comma));

        var a = $WH.ce('a');
        a.href = '?' + page + '=' + list[i][0];
        if (page == 'class')
            a.className = 'c' + list[i][0];
        $WH.ae(a, $WH.ct(list[i][1]));
        $WH.ae(td, a);
    }
}

function listText(list) {
    return list.map(function(x) { return x[1]; }).join(' ');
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
            width: '15%',
            compute: function(isc, td) {
                if (!isc.skills.length)
                    return -1;

                linkList(td, isc.skills, 'spell');
            },
            getVisibleText: function(isc) {
                return listText(isc.skills);
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(listText(a.skills), listText(b.skills));
            }
        },
        {
            id: 'classes',
            name: LANG.tab_classes,
            type: 'text',
            align: 'left',
            width: '30%',
            compute: function(isc, td) {
                if (!isc.classes.length)
                    return -1;

                linkList(td, isc.classes, 'class');
            },
            getVisibleText: function(isc) {
                return listText(isc.classes);
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.classes.length, b.classes.length) || $WH.strcmp(listText(a.classes), listText(b.classes));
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
