const mapElement = document.getElementById('map');
const mapHouseList = document.getElementById('mapHouseList');
const mapHouseCount = document.getElementById('mapHouseCount');
const mapHouseSort = document.getElementById('mapHouseSort');

if (mapElement && mapHouseList && mapHouseCount && mapHouseSort) {
    const campusLat = Number(mapElement.dataset.campusLat);
    const campusLng = Number(mapElement.dataset.campusLng);
    const campusName = mapElement.dataset.campusName || 'Campus';
    const map = L.map(mapElement).setView([campusLat, campusLng], 14);
    const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        attribution: 'Tiles &copy; Esri — Source: Esri, Vantor, Earthstar Geographics, and the GIS User Community'
    }).addTo(map);
    const streetLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    });

    L.control.layers({
        'Satellite imagery': satelliteLayer,
        'Street map': streetLayer
    }, null, { collapsed: true }).addTo(map);

    L.marker([campusLat, campusLng], {
        icon: createBoardEaseMapIcon('campus'),
        title: campusName,
        alt: 'Reference place location'
    }).addTo(map).bindPopup(campusName);

    const houseMarkers = new Map();
    let houses = [];
    let selectedHouseId = null;

    const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    })[character]);

    const formatRate = (rate) => new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2
    }).format(rate);

    const selectHouse = (houseId, moveMap) => {
        const house = houses.find((listing) => listing.id === houseId);
        const marker = houseMarkers.get(houseId);
        if (!house || !marker) {
            return;
        }

        if (selectedHouseId !== null && selectedHouseId !== houseId) {
            houseMarkers.get(selectedHouseId)?.setIcon(createBoardEaseMapIcon('house'));
        }
        selectedHouseId = houseId;
        marker.setIcon(createBoardEaseMapIcon('house', true));

        mapHouseList.querySelectorAll('.map-house-card.is-selected').forEach((card) => {
            card.classList.remove('is-selected');
            card.removeAttribute('aria-current');
        });
        const card = mapHouseList.querySelector(`[data-house-id="${houseId}"]`);
        if (card) {
            card.classList.add('is-selected');
            card.setAttribute('aria-current', 'true');
        }

        if (moveMap) {
            if (window.matchMedia('(max-width: 991.98px)').matches) {
                mapElement.scrollIntoView({ behavior: 'instant', block: 'center' });
            }
            const target = L.latLng(house.latitude, house.longitude);
            const targetZoom = Math.max(map.getZoom(), 15);
            if (map.getCenter().distanceTo(target) < 1 && map.getZoom() === targetZoom) {
                marker.openPopup();
            } else {
                map.once('moveend', () => marker.openPopup());
                map.flyTo(target, targetZoom, { duration: 0.45 });
            }
        }
    };

    const buildHouseCard = (house) => {
        const card = document.createElement('article');
        card.className = 'map-house-card';
        card.dataset.houseId = String(house.id);

        const focusButton = document.createElement('button');
        focusButton.className = 'map-house-card-map';
        focusButton.type = 'button';
        focusButton.setAttribute('aria-label', `Show ${house.name} on the map`);
        focusButton.addEventListener('click', () => selectHouse(house.id, true));

        const image = document.createElement('img');
        image.className = 'map-house-photo';
        image.src = house.cover_image;
        image.alt = '';
        image.loading = 'lazy';
        focusButton.append(image);

        const details = document.createElement('span');
        details.className = 'map-house-card-copy';

        const name = document.createElement('span');
        name.className = 'map-house-name';
        name.textContent = house.name;
        details.append(name);

        const category = document.createElement('span');
        category.className = 'map-house-category';
        category.textContent = house.category_name || 'General';
        details.append(category);

        const address = document.createElement('span');
        address.className = 'map-house-address';
        address.textContent = house.address;
        details.append(address);

        const distance = document.createElement('span');
        distance.className = 'map-house-distance';
        distance.innerHTML = '<i class="bi bi-geo-alt" aria-hidden="true"></i>';
        distance.append(document.createTextNode(house.distance_label));
        details.append(distance);

        const price = document.createElement('span');
        price.className = 'map-house-price';
        price.textContent = house.lowest_rate > 0
            ? `${formatRate(house.lowest_rate)} / month`
            : 'No vacant rooms listed';
        details.append(price);
        focusButton.append(details);
        card.append(focusButton);

        const viewLink = document.createElement('a');
        viewLink.className = 'map-house-view-link';
        viewLink.href = `house.php?id=${house.id}`;
        viewLink.textContent = 'View house';
        const arrow = document.createElement('i');
        arrow.className = 'bi bi-arrow-right';
        arrow.setAttribute('aria-hidden', 'true');
        viewLink.append(arrow);
        card.append(viewLink);

        return card;
    };

    const renderHouseList = () => {
        const sortedHouses = [...houses];
        if (mapHouseSort.value === 'rate') {
            sortedHouses.sort((a, b) => {
                const rateA = a.lowest_rate > 0 ? a.lowest_rate : Number.POSITIVE_INFINITY;
                const rateB = b.lowest_rate > 0 ? b.lowest_rate : Number.POSITIVE_INFINITY;
                return rateA - rateB || a.distance_km - b.distance_km;
            });
        } else if (mapHouseSort.value === 'name') {
            sortedHouses.sort((a, b) => a.name.localeCompare(b.name));
        } else {
            sortedHouses.sort((a, b) => a.distance_km - b.distance_km);
        }

        mapHouseList.replaceChildren();
        sortedHouses.forEach((house) => mapHouseList.append(buildHouseCard(house)));
        mapHouseCount.textContent = `${houses.length} ${houses.length === 1 ? 'house' : 'houses'} mapped`;

        if (houses.length === 0) {
            const emptyMessage = document.createElement('p');
            emptyMessage.className = 'map-list-status';
            emptyMessage.textContent = 'No boarding houses with saved map locations yet.';
            mapHouseList.append(emptyMessage);
        }
    };

    mapHouseSort.addEventListener('change', renderHouseList);

    fetch(window.BOARDEASE_HOUSES_API || 'api/houses.php')
        .then((response) => {
            if (!response.ok) {
                throw new Error('Could not load boarding house locations.');
            }
            return response.json();
        })
        .then((listings) => {
            houses = listings.map((house) => ({
                ...house,
                id: Number(house.id),
                latitude: Number(house.latitude),
                longitude: Number(house.longitude),
                lowest_rate: Number(house.lowest_rate),
                distance_km: Number(house.distance_km)
            }));

            const bounds = L.latLngBounds([[campusLat, campusLng]]);
            houses.forEach((house) => {
                const marker = L.marker([house.latitude, house.longitude], {
                    icon: createBoardEaseMapIcon('house'),
                    title: house.name,
                    alt: 'Boarding house location'
                }).addTo(map);
                houseMarkers.set(house.id, marker);
                bounds.extend([house.latitude, house.longitude]);
                marker.on('click', () => selectHouse(house.id, false));

                const houseLink = `<a href="house.php?id=${house.id}" class="map-popup-link">View house <i class="bi bi-arrow-right" aria-hidden="true"></i></a>`;
                const popupMinWidth = Math.min(280, Math.max(180, mapElement.clientWidth - 74));
                marker.bindPopup(`
                    <div class="map-popup">
                        <img class="map-popup-photo" src="${escapeHtml(house.cover_image)}" alt="${escapeHtml(house.name)}">
                        <div class="map-popup-details">
                            <div class="map-popup-title-row">
                                <h3>${escapeHtml(house.name)}</h3>
                                <span class="map-popup-category">${escapeHtml(house.category_name || 'General')}</span>
                            </div>
                            <p class="map-popup-address"><i class="bi bi-geo-alt" aria-hidden="true"></i>${escapeHtml(house.address)}</p>
                            <p class="map-popup-distance"><i class="bi bi-pin-map" aria-hidden="true"></i>${escapeHtml(house.distance_label)}</p>
                            <div class="map-popup-footer">
                                <div class="map-popup-rate">
                                    <span>${house.lowest_rate > 0 ? 'Lowest rate' : 'Availability'}</span>
                                    <strong>${house.lowest_rate > 0 ? `${escapeHtml(formatRate(house.lowest_rate))} / month` : 'No vacant rooms listed'}</strong>
                                </div>
                                ${houseLink}
                            </div>
                        </div>
                    </div>
                `, { maxWidth: 420, minWidth: popupMinWidth, autoPanPadding: [12, 12] });
            });

            renderHouseList();
            map.fitBounds(bounds.pad(0.15), { maxZoom: 14 });
            window.setTimeout(() => map.invalidateSize(), 0);
        })
        .catch((error) => {
            console.error(error);
            mapHouseCount.textContent = 'Locations unavailable';
            mapHouseList.replaceChildren();
            const notice = document.createElement('p');
            notice.className = 'map-load-error';
            notice.setAttribute('role', 'status');
            notice.textContent = 'Property locations could not be loaded. Please try again.';
            mapHouseList.append(notice);
        });
}
