Listview.templates.gametip = {
    searchable: 1,                                          // rows come in id order

    columns: [
        {
            id: 'text',
            name: LANG.text,
            type: 'text',
            align: 'left',
            value: 'text',
            compute: function(t, td) {
                $WH.ae(td, $WH.ct(t.text));
            },
            getVisibleText: function(t) {
                return t.text;
            }
        }
    ]
}
