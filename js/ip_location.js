// Listing formatter — must be a global (listingFormatter calls window[name]).
var ipLocationGeoApplied = function(colNumber, row) {
    var cell = $('td:eq(' + colNumber + ')', row);
    var raw = parseInt(cell.text(), 10);
    if (raw === 0) {
        cell.text(i18n.t('ip_location.column.geo_pending'));
        return;
    }
    if (raw > 0) {
        var date = new Date(raw * 1000);
        cell.html('<span title="' + date + '">' + moment(date).fromNow() + '</span>');
        return;
    }
    cell.text('');
};
