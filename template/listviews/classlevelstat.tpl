Listview.templates.classlevelstat = (function() {
// a right-aligned number with thousands separators, empty when 0
function numCol(id, name) {
    return {
        id: id,
        name: name,
        value: id,
        width: '20%',
        compute: function(r, td) {
            if (!r[id])
                return -1;

            return $WH.number_format(r[id]);
        }
    };
}

return {
    searchable: 1,                                          // rows come in level order

    columns: [
        {
            id: 'level',
            name: LANG.level,
            value: 'level',
            width: '15%',
            compute: function(r, td) {
                var a = $WH.ce('a');
                a.href = this.getItemLink(r);
                $WH.ae(a, $WH.ct(r.level));
                $WH.ae(td, a);
            },
            getVisibleText: function(r) {
                return String(r.level);
            }
        },
        numCol('basehp',   LANG.classlevelstat_basehp),
        numCol('basemana', LANG.classlevelstat_basemana),
        numCol('xp',       LANG.classlevelstat_xp)
    ],

    getItemLink: function(r) {
        return '?classlevelstat=' + r.classId + '.' + r.level;
    }
}
})();
