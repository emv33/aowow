Listview.templates.serverstring = {
    searchable: 1,                                          // rows come in entry order

    columns: [
        {
            id: 'text',
            name: LANG.serverstring_text,
            type: 'text',
            align: 'left',
            value: 'text',
            compute: function(s, td) {
                var a = $WH.ce('a');
                a.style.fontFamily = 'Verdana, sans-serif';
                a.style.whiteSpace = 'pre-wrap';
                a.href = this.getItemLink(s);
                $WH.ae(a, $WH.ct(s.text));
                $WH.ae(td, a);
            },
            getVisibleText: function(s) {
                return s.text;
            }
        }
    ],

    getItemLink: function(s) {
        return '?serverstring=' + s.id;
    }
}
