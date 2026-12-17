Listview.templates.loadingscreen = {
    searchable: 1,                                          // rows come in id order

    columns: [
        {
            id: 'name',
            name: LANG.name,
            type: 'text',
            align: 'left',
            value: 'name',
            compute: function(ls, td) {
                var a = $WH.ce('a');
                a.style.fontFamily = 'Verdana, sans-serif';
                a.href = this.getItemLink(ls);
                $WH.ae(a, $WH.ct(ls.name));
                $WH.ae(td, a);

                // the image opens in the screenshot viewer, without leaving the listing
                if (ls.image) {
                    var v = $WH.ce('a');
                    v.href = ls.image;
                    v.className = 'q1';
                    v.onclick = function(e) {               // Listview.itemClick() leaves a click on a link alone
                        if (!g_isLeftClick(e))
                            return;

                        g_screenshots['loadingscreen' + ls.id] = [{ url: ls.image, caption: ls.name, resize: true, aspect: 4 / 3, noMarkup: true }];   // the client stretches it to 4:3
                        ScreenshotViewer.show({ screenshots: 'loadingscreen' + ls.id, pos: 0 });
                        return false;
                    };
                    $WH.ae(v, $WH.ct(LANG.loadingscreen_view));
                    $WH.ae(td, $WH.ct(' ('));
                    $WH.ae(td, v);
                    $WH.ae(td, $WH.ct(')'));
                }
            },
            getVisibleText: function(ls) {
                return ls.name;
            }
        },
        {
            id: 'maps',
            name: LANG.loadingscreen_maps,
            type: 'text',
            align: 'left',
            width: '40%',
            compute: function(ls, td) {
                if (!ls.maps.length)
                    return -1;

                $WH.ae(td, $WH.ct(ls.maps.join(', ')));
            },
            getVisibleText: function(ls) {
                return ls.maps.join(' ');
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.maps.join(', '), b.maps.join(', '));
            }
        },
        {
            id: 'zones',
            name: LANG.tab_zones,
            value: 'zones',
            width: '10%',
            compute: function(ls, td) {
                if (!ls.zones)
                    return -1;

                return ls.zones;
            }
        },
        {
            id: 'wide',
            name: LANG.loadingscreen_wide,
            width: '10%',
            compute: function(ls, td) {
                return ls.wide ? LANG.yes : '';
            },
            getVisibleText: function(ls) {
                return ls.wide ? LANG.yes : '';
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.wide || 0, b.wide || 0);
            }
        }
    ],

    getItemLink: function(ls) {
        return '?loadingscreen=' + ls.id;
    }
}
