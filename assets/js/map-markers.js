function createBoardEaseMapIcon(type, selected = false) {
    const isCampus = type === 'campus';
    const markerClass = isCampus ? 'campus' : 'house';
    const iconClass = isCampus ? 'bi-mortarboard-fill' : 'bi-house-fill';
    const selectedClass = selected ? ' boardease-map-marker-pin--selected' : '';

    return L.divIcon({
        className: 'boardease-map-marker',
        html: `<span class="boardease-map-marker-pin boardease-map-marker-pin--${markerClass}${selectedClass}"><i class="bi ${iconClass}" aria-hidden="true"></i></span>`,
        iconSize: selected ? [46, 56] : [32, 40],
        iconAnchor: selected ? [23, 53] : [16, 38],
        popupAnchor: selected ? [0, -50] : [0, -36]
    });
}
