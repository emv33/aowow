Listview.templates.loadingscreen = (function() {
// the standard and widescreen version as one collection in the screenshot viewer, each stretched to the
// width:height the client shows it at; [url, width, height] per version
function viewLink(ls, pos) {
    var shots = [];
    if (ls.image)
        shots.push({ url: ls.image[0], caption: ls.name, resize: true, aspect: ls.image[1] / ls.image[2], noMarkup: true });
    if (ls.imageWide)
        shots.push({ url: ls.imageWide[0], caption: ls.name + LANG.dash + LANG.loadingscreen_wide, resize: true, aspect: ls.imageWide[1] / ls.imageWide[2], noMarkup: true });

    var a = $WH.ce('a');
    a.href = shots[pos].url;
    a.onclick = function(e) {                               // Listview.itemClick() leaves a click on a link alone
        if (!g_isLeftClick(e))
            return;

        g_screenshots['loadingscreen' + ls.id] = shots;
        ScreenshotViewer.show({ screenshots: 'loadingscreen' + ls.id, pos: pos });
        return false;
    };
    $WH.ae(a, $WH.ct(LANG.loadingscreen_view));

    return a;
}

return {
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
                    $WH.ae(td, $WH.ct(' ('));
                    $WH.ae(td, viewLink(ls, 0));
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
                if (ls.id < 0) {
                    var s = $WH.ce('span');
                    s.className = 'q0';
                    $WH.ae(s, $WH.ct(LANG.loadingscreen_unref));
                    $WH.ae(td, s);
                    return;
                }

                if (!ls.maps.length)
                    return -1;

                // past a few, only their number - every name in its tooltip
                if (ls.maps.length > 5) {
                    var s = $WH.ce('span');
                    s.className = 'tip';
                    $WH.ae(s, $WH.ct($WH.sprintf(LANG.loadingscreen_nmaps, ls.maps.length)));
                    $WH.Tooltip.simple(s, ls.maps.map(function(m) { return $WH.htmlentities(m); }).join('<br />'), null, true);
                    $WH.ae(td, s);
                    return;
                }

                $WH.ae(td, $WH.ct(ls.maps.join(', ')));
            },
            getVisibleText: function(ls) {
                return ls.maps.join(' ');
            },
            sortFunc: function(a, b, col) {
                // by how many maps first, so the counted rows sort together
                return $WH.strcmp(a.maps.length > 5 ? a.maps.length : 0, b.maps.length > 5 ? b.maps.length : 0) || $WH.strcmp(a.maps.join(', '), b.maps.join(', '));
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
                if (!ls.wide && !ls.imageWide)
                    return '';

                $WH.ae(td, $WH.ct(LANG.yes));

                // the widescreen version, after the standard one in the viewer when both were extracted
                if (ls.imageWide) {
                    $WH.ae(td, $WH.ct(' ('));
                    $WH.ae(td, viewLink(ls, ls.image ? 1 : 0));
                    $WH.ae(td, $WH.ct(')'));
                }
            },
            getVisibleText: function(ls) {
                return ls.wide || ls.imageWide ? LANG.yes : '';
            },
            sortFunc: function(a, b, col) {
                return $WH.strcmp(a.wide || a.imageWide ? 1 : 0, b.wide || b.imageWide ? 1 : 0);
            }
        }
    ],

    // an image no LoadingScreens.dbc row names (negative id) is addressed by its file name
    getItemLink: function(ls) {
        return '?loadingscreen=' + (ls.id < 0 ? ls.file : ls.id);
    }
}
})();
