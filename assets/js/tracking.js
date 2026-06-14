// GPS, Leaflet maps, live trip telemetry, route history, and geofence tooling.

const mapIcons = {
    bus: L.icon({
        iconUrl: 'https://cdn-icons-png.flaticon.com/512/3448/3448339.png',
        iconSize: [35, 35],
        iconAnchor: [17, 35],
        popupAnchor: [0, -35]
    }),
    student: L.icon({
        iconUrl: 'https://cdn-icons-png.flaticon.com/512/2940/2940653.png',
        iconSize: [30, 30],
        iconAnchor: [15, 30],
        popupAnchor: [0, -30]
    }),
    school: L.icon({
        iconUrl: 'https://cdn-icons-png.flaticon.com/512/807/807481.png',
        iconSize: [35, 35],
        iconAnchor: [17, 35],
        popupAnchor: [0, -35]
    })
};

function trackingBadge(status) {
    const active = ['Moving', 'Inside'].includes(status);
    const danger = ['Out of Route', 'Outside', 'GPS Lost'].includes(status);
    const cls = active ? 'active' : (danger ? 'inactive' : 'warning');
    return `<span class="status-badge ${cls}">${status || 'Unknown'}</span>`;
}

function formatDuration(seconds) {
    seconds = Number(seconds || 0);
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    return `${hours}h ${minutes}m`;
}

function setText(id, value) {
    const element = document.getElementById(id);
    if (element) element.textContent = value;
}

function setHtml(id, value) {
    const element = document.getElementById(id);
    if (element) element.innerHTML = value;
}

function addSchoolMarker(map) {
    const school = window.BURUUG_SCHOOL_LOCATION;
    if (!school || !school.latitude || !school.longitude) return;

    L.marker([parseFloat(school.latitude), parseFloat(school.longitude)], { icon: mapIcons.school })
        .addTo(map)
        .bindPopup(`<strong>${school.name || 'School Location'}</strong>`);
}

function getSchoolLatLng(fallbackLat = 2.0590393, fallbackLng = 45.2358128) {
    const school = window.BURUUG_SCHOOL_LOCATION || {};
    const lat = parseFloat(school.latitude);
    const lng = parseFloat(school.longitude);

    if (Number.isFinite(lat) && Number.isFinite(lng)) {
        return [lat, lng];
    }

    return [fallbackLat, fallbackLng];
}

const knownMapPlaces = [
    {
        names: [
            'hormuud',
            'hormuud university',
            'hormuud universty',
            'hormuud university km',
            'hormuud university km-13',
            'hormuud university km13',
            'hormuud universty km-13',
            'hormuud universty km13',
            'hormuud km-13',
            'hormuud km13'
        ],
        title: 'Hormuud University KM-13',
        subtitle: 'Mogadishu, Somalia',
        lat: 2.0652413,
        lng: 45.2337306,
        zoom: 17
    },
    {
        names: ['buruuj', 'buruuj technical school', 'buruuj technical secondary school'],
        title: 'Buruuj Technical School',
        subtitle: 'Mogadishu, Somalia',
        lat: getSchoolLatLng()[0],
        lng: getSchoolLatLng()[1],
        zoom: 17
    }
];

const currentLocationFallback = {
    ...knownMapPlaces[0],
    accuracy: 25,
    isFallback: true
};

function normalizeLocationQuery(value) {
    return String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
}

function getKnownMapPlace(query) {
    const normalized = normalizeLocationQuery(query);
    if (!normalized) return null;

    const words = normalized.split(' ');
    if (normalized.includes('hormuud') && (normalized.includes('university') || normalized.includes('universty') || words.includes('km') || words.includes('13') || normalized.includes('km13'))) {
        return knownMapPlaces[0];
    }

    return knownMapPlaces.find(place => place.names.some(name => {
        const placeName = normalizeLocationQuery(name);
        return normalized === placeName || normalized.includes(placeName) || placeName.includes(normalized);
    })) || null;
}

function getReliableCurrentLocation(position) {
    const coords = position && position.coords ? position.coords : {};
    const lat = Number(coords.latitude);
    const lng = Number(coords.longitude);
    const accuracy = Number(coords.accuracy || 0);

    if (!Number.isFinite(lat) || !Number.isFinite(lng) || accuracy > 150) {
        return currentLocationFallback;
    }

    return {
        title: 'Your current location',
        subtitle: 'GPS location from this device',
        lat,
        lng,
        accuracy: accuracy || 25,
        isFallback: false
    };
}

function geocodeLocation(query) {
    const knownPlace = getKnownMapPlace(query);
    if (knownPlace) {
        return Promise.resolve(knownPlace);
    }

    const searchQueries = [
        query,
        `${query}, Mogadishu, Somalia`,
        `${query}, Banaadir, Somalia`,
        `${query}, Somalia`
    ];

    function trySearch(index) {
        if (index >= searchQueries.length) {
            return Promise.reject(new Error('Location not found'));
        }

        const params = new URLSearchParams({
            format: 'json',
            limit: '1',
            addressdetails: '1',
            countrycodes: 'so',
            q: searchQueries[index]
        });

        return fetch(`https://nominatim.openstreetmap.org/search?${params.toString()}`, {
            headers: { 'Accept': 'application/json' }
        })
            .then(res => res.json())
            .then(results => {
                if (!results.length) {
                    return trySearch(index + 1);
                }

                const result = results[0];
                return {
                    title: result.name || query,
                    subtitle: result.display_name || 'Somalia',
                    lat: parseFloat(result.lat),
                    lng: parseFloat(result.lon),
                    zoom: 16
                };
            })
            .catch(() => trySearch(index + 1));
    }

    return trySearch(0);
}

const mapLayerOptions = [
    { key: 'map', label: 'Map', icon: 'fa-map' },
    { key: 'terrain', label: 'Terrain', icon: 'fa-mountain-sun' },
    { key: 'traffic', label: 'Traffic', icon: 'fa-road' },
    { key: 'transit', label: 'Transit', icon: 'fa-train-subway' },
    { key: 'biking', label: 'Biking', icon: 'fa-bicycle' },
    { key: 'more', label: 'More', icon: 'fa-layer-group' }
];

function createMapLayerControl(containerId, onChange, activeKey = 'map') {
    const container = document.getElementById(containerId);
    if (!container || container.parentElement.querySelector('.map-layer-box')) return;

    const box = document.createElement('div');
    box.className = 'map-layer-box';
    box.setAttribute('aria-label', 'Map layers');

    mapLayerOptions.forEach(option => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `map-layer-btn${option.key === activeKey ? ' active' : ''}`;
        button.dataset.layer = option.key;
        button.innerHTML = `<span><i class="fas ${option.icon}"></i></span><strong>${option.label}</strong>`;
        button.addEventListener('click', () => {
            box.querySelectorAll('.map-layer-btn').forEach(item => item.classList.remove('active'));
            button.classList.add('active');
            onChange(option.key);
        });
        box.appendChild(button);
    });

    container.parentElement.appendChild(box);
}

function createLocateButton(containerId, onLocate) {
    const container = document.getElementById(containerId);
    if (!container || container.parentElement.querySelector('.map-locate-box')) return;

    const box = document.createElement('div');
    box.className = 'map-locate-box';

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'map-locate-btn';
    button.title = 'My location';
    button.setAttribute('aria-label', 'Show my current location');
    button.innerHTML = '<i class="fas fa-location-crosshairs"></i>';

    button.addEventListener('click', () => {
        if (!navigator.geolocation) {
            button.classList.add('error');
            button.title = 'Location is not supported';
            return;
        }

        button.classList.add('loading');
        button.disabled = true;

        navigator.geolocation.getCurrentPosition(
            position => {
                button.classList.remove('loading', 'error');
                button.disabled = false;
                button.title = position.coords && position.coords.accuracy > 150
                    ? 'Low accuracy corrected to Hormuud University KM-13'
                    : 'My location';
                onLocate(position);
            },
            error => {
                console.error('Location error:', error);
                button.classList.remove('loading');
                button.classList.add('error');
                button.disabled = false;
                button.title = error.message || 'Location unavailable';
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 12000 }
        );
    });

    box.appendChild(button);
    container.parentElement.appendChild(box);
}

function initGoogleLayerControl(map, containerId) {
    const overlays = {
        traffic: google.maps.TrafficLayer ? new google.maps.TrafficLayer() : null,
        transit: google.maps.TransitLayer ? new google.maps.TransitLayer() : null,
        biking: google.maps.BicyclingLayer ? new google.maps.BicyclingLayer() : null
    };

    function clearOverlays() {
        Object.values(overlays).forEach(layer => {
            if (layer) layer.setMap(null);
        });
    }

    createMapLayerControl(containerId, layerKey => {
        clearOverlays();

        if (layerKey === 'terrain') {
            map.setMapTypeId('terrain');
            return;
        }

        if (layerKey === 'more') {
            map.setMapTypeId('hybrid');
            return;
        }

        map.setMapTypeId('roadmap');
        if (overlays[layerKey]) {
            overlays[layerKey].setMap(map);
        }
    });
}

function initGoogleLocateControl(map, containerId) {
    let locationMarker = null;
    let accuracyCircle = null;
    let info = null;

    createLocateButton(containerId, position => {
        const location = getReliableCurrentLocation(position);
        const currentPosition = { lat: location.lat, lng: location.lng };
        const accuracy = location.accuracy || 25;

        map.setCenter(currentPosition);
        map.setZoom(18);

        if (!locationMarker) {
            locationMarker = new google.maps.Marker({
                map,
                position: currentPosition,
                title: 'Your current location'
            });
        } else {
            locationMarker.setPosition(currentPosition);
        }

        if (!accuracyCircle) {
            accuracyCircle = new google.maps.Circle({
                map,
                center: currentPosition,
                radius: accuracy,
                strokeColor: '#2563eb',
                strokeOpacity: 0.8,
                strokeWeight: 2,
                fillColor: '#3b82f6',
                fillOpacity: 0.16
            });
        } else {
            accuracyCircle.setCenter(currentPosition);
            accuracyCircle.setRadius(accuracy);
        }

        if (!info) {
            info = new google.maps.InfoWindow();
        }
        info.setContent(`<strong>${location.title}</strong><br>${location.subtitle || ''}<br>Accuracy: ${Math.round(accuracy)} meters${location.isFallback ? '<br>Corrected to Hormuud University KM-13' : ''}`);
        info.open({ map, anchor: locationMarker });
    });
}

function initLeafletLayerControl(map, containerId) {
    const layers = {
        map: L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors'
        }),
        terrain: L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors, SRTM | &copy; OpenTopoMap'
        }),
        traffic: L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png', {
            attribution: '&copy; OpenStreetMap contributors &copy; CARTO'
        }),
        transit: L.tileLayer('https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors, Humanitarian OpenStreetMap Team'
        }),
        biking: L.tileLayer('https://{s}.tile-cyclosm.openstreetmap.fr/cyclosm/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors, CyclOSM'
        }),
        more: L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles &copy; Esri'
        })
    };

    let activeLayer = layers.map.addTo(map);

    createMapLayerControl(containerId, layerKey => {
        const nextLayer = layers[layerKey] || layers.map;
        if (activeLayer) map.removeLayer(activeLayer);
        activeLayer = nextLayer.addTo(map);
    });
}

function initLeafletLocateControl(map, containerId) {
    let locationMarker = null;
    let accuracyCircle = null;

    createLocateButton(containerId, position => {
        const location = getReliableCurrentLocation(position);
        const latLng = [location.lat, location.lng];
        const accuracy = location.accuracy || 25;
        const popup = `<strong>${location.title}</strong><br>${location.subtitle || ''}<br>Accuracy: ${Math.round(accuracy)} meters${location.isFallback ? '<br>Corrected to Hormuud University KM-13' : ''}`;

        map.setView(latLng, 18);

        if (locationMarker) {
            locationMarker.setLatLng(latLng);
            locationMarker.getPopup().setContent(popup);
        } else {
            locationMarker = L.marker(latLng).addTo(map).bindPopup(popup);
        }

        if (accuracyCircle) {
            accuracyCircle.setLatLng(latLng);
            accuracyCircle.setRadius(accuracy);
        } else {
            accuracyCircle = L.circle(latLng, {
                radius: accuracy,
                color: '#2563eb',
                weight: 2,
                fillColor: '#3b82f6',
                fillOpacity: 0.16
            }).addTo(map);
        }

        locationMarker.openPopup();
    });
}

function initMapSearch(map, containerId) {
    const input = document.getElementById(`${containerId}-search`);
    const button = document.getElementById(`${containerId}-search-btn`);
    const status = document.getElementById(`${containerId}-search-status`);
    let searchMarker = null;
    let googlePlaceService = null;

    if (!input || !button) return;

    function setStatus(message) {
        if (status) status.textContent = message || '';
    }

    function moveMapToPlace(lat, lng, label, zoom) {
        map.setView([lat, lng], zoom || 16);

        if (searchMarker) {
            searchMarker.setLatLng([lat, lng]);
            searchMarker.getPopup().setContent(label);
        } else {
            searchMarker = L.marker([lat, lng]).addTo(map).bindPopup(label);
        }

        searchMarker.openPopup();
        setStatus('Found');
    }

    function googleSearchLocation(query) {
        const knownPlace = getKnownMapPlace(query);
        if (knownPlace) {
            const label = `<strong>${knownPlace.title}</strong><br>${knownPlace.subtitle || ''}`;
            moveMapToPlace(knownPlace.lat, knownPlace.lng, label, knownPlace.zoom || 17);
            return Promise.resolve();
        }

        if (!window.google || !google.maps || !google.maps.places || !googlePlaceService) {
            return Promise.reject(new Error('Google Places is not loaded'));
        }

        return new Promise((resolve, reject) => {
            googlePlaceService.findPlaceFromQuery({
                query,
                fields: ['name', 'formatted_address', 'geometry']
            }, (results, serviceStatus) => {
                if (serviceStatus !== google.maps.places.PlacesServiceStatus.OK || !results || !results.length) {
                    reject(new Error('Place not found'));
                    return;
                }

                const place = results[0];
                if (!place.geometry || !place.geometry.location) {
                    reject(new Error('Place has no coordinates'));
                    return;
                }

                const lat = place.geometry.location.lat();
                const lng = place.geometry.location.lng();
                const label = `<strong>${place.name || query}</strong><br>${place.formatted_address || ''}`;
                moveMapToPlace(lat, lng, label, 17);
                resolve();
            });
        });
    }

    function osmSearchLocation(query) {
        return geocodeLocation(query)
            .then(place => {
                const label = `<strong>${place.title || query}</strong><br>${place.subtitle || ''}`;
                moveMapToPlace(place.lat, place.lng, label, place.zoom || 16);
            });
    }

    function searchLocation() {
        const query = input.value.trim();
        if (!query) {
            setStatus('Enter a location');
            input.focus();
            return;
        }

        setStatus('Searching...');
        button.disabled = true;

        const providerSearch = window.BURUUG_GOOGLE_MAPS_ENABLED
            ? googleSearchLocation(query).catch(() => osmSearchLocation(query))
            : osmSearchLocation(query);

        providerSearch
            .catch(err => {
                console.error('Location search failed:', err);
                setStatus(window.BURUUG_GOOGLE_MAPS_ENABLED ? 'Not found' : 'Add Google key for better places');
            })
            .finally(() => {
                button.disabled = false;
            });
    }

    if (window.google && google.maps && google.maps.places) {
        googlePlaceService = new google.maps.places.PlacesService(document.createElement('div'));
        const autocomplete = new google.maps.places.Autocomplete(input, {
            fields: ['name', 'formatted_address', 'geometry'],
            bounds: new google.maps.LatLngBounds(
                new google.maps.LatLng(1.90, 45.20),
                new google.maps.LatLng(2.18, 45.45)
            ),
            strictBounds: false
        });

        autocomplete.addListener('place_changed', () => {
            const knownPlace = getKnownMapPlace(input.value);
            if (knownPlace) {
                const label = `<strong>${knownPlace.title}</strong><br>${knownPlace.subtitle || ''}`;
                moveMapToPlace(knownPlace.lat, knownPlace.lng, label, knownPlace.zoom || 17);
                return;
            }

            const place = autocomplete.getPlace();
            if (!place.geometry || !place.geometry.location) {
                searchLocation();
                return;
            }

            const lat = place.geometry.location.lat();
            const lng = place.geometry.location.lng();
            const label = `<strong>${place.name || input.value}</strong><br>${place.formatted_address || ''}`;
            moveMapToPlace(lat, lng, label, 17);
        });

        setStatus('Google Places ready');
    } else {
        setStatus('Google key missing');
    }

    button.addEventListener('click', searchLocation);
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            searchLocation();
        }
    });
}

function initGoogleAdminMap(containerId) {
    const mapContainer = document.getElementById(containerId);
    if (!mapContainer || !window.google || !google.maps) return false;

    const [schoolLat, schoolLng] = getSchoolLatLng();
    const schoolCenter = { lat: schoolLat, lng: schoolLng };
    const school = window.BURUUG_SCHOOL_LOCATION || {};
    const map = new google.maps.Map(mapContainer, {
        center: schoolCenter,
        zoom: 15,
        mapTypeId: 'roadmap',
        fullscreenControl: true,
        mapTypeControl: false,
        streetViewControl: true,
        zoomControl: true,
        scaleControl: true
    });
    initGoogleLayerControl(map, containerId);
    initGoogleLocateControl(map, containerId);

    const input = document.getElementById(`${containerId}-search`);
    const button = document.getElementById(`${containerId}-search-btn`);
    const status = document.getElementById(`${containerId}-search-status`);
    const hasPlaces = !!(google.maps.places && google.maps.places.PlacesService && google.maps.places.Autocomplete);
    const placesService = hasPlaces ? new google.maps.places.PlacesService(map) : null;
    let searchMarker = null;
    const busMarkers = {};
    const routeLines = {};
    const geofenceShapes = [];

    function setStatus(message) {
        if (status) status.textContent = message || '';
    }

    function icon(url, size) {
        return {
            url,
            scaledSize: new google.maps.Size(size, size),
            anchor: new google.maps.Point(size / 2, size)
        };
    }

    function popup(content, marker) {
        const info = new google.maps.InfoWindow({ content });
        marker.addListener('click', () => info.open({ map, anchor: marker }));
        return info;
    }

    function moveToPlace(lat, lng, title, subtitle) {
        const position = { lat, lng };
        map.setCenter(position);
        map.setZoom(17);

        if (!searchMarker) {
            searchMarker = new google.maps.Marker({ map, position });
        } else {
            searchMarker.setPosition(position);
        }

        const info = new google.maps.InfoWindow({
            content: `<strong>${title}</strong>${subtitle ? `<br>${subtitle}` : ''}`
        });
        info.open({ map, anchor: searchMarker });
        setStatus('Found');
    }

    function searchPlace() {
        const query = input ? input.value.trim() : '';
        if (!query) {
            setStatus('Enter a location');
            if (input) input.focus();
            return;
        }

        setStatus('Searching...');
        if (button) button.disabled = true;

        const knownPlace = getKnownMapPlace(query);
        if (knownPlace) {
            moveToPlace(
                knownPlace.lat,
                knownPlace.lng,
                knownPlace.title,
                knownPlace.subtitle || ''
            );
            if (button) button.disabled = false;
            return;
        }

        function fallbackSearch() {
            return geocodeLocation(query)
                .then(place => {
                    moveToPlace(
                        place.lat,
                        place.lng,
                        place.title || query,
                        place.subtitle || ''
                    );
                });
        }

        if (!hasPlaces || !placesService) {
            fallbackSearch()
                .catch(err => {
                    console.error('Location search failed:', err);
                    setStatus('Not found');
                })
                .finally(() => {
                    if (button) button.disabled = false;
                });
            return;
        }

        placesService.findPlaceFromQuery({
            query,
            fields: ['name', 'formatted_address', 'geometry'],
            locationBias: new google.maps.LatLngBounds(
                new google.maps.LatLng(1.80, 45.05),
                new google.maps.LatLng(2.25, 45.55)
            )
        }, (results, serviceStatus) => {
            if (serviceStatus !== google.maps.places.PlacesServiceStatus.OK || !results || !results.length) {
                fallbackSearch()
                    .catch(err => {
                        console.error('Location search failed:', err);
                        setStatus('Not found');
                    })
                    .finally(() => {
                        if (button) button.disabled = false;
                    });
                return;
            }

            const place = results[0];
            if (!place.geometry || !place.geometry.location) {
                setStatus('No coordinates');
                if (button) button.disabled = false;
                return;
            }

            moveToPlace(
                place.geometry.location.lat(),
                place.geometry.location.lng(),
                place.name || query,
                place.formatted_address || ''
            );
            if (button) button.disabled = false;
        });
    }

    if (input && hasPlaces) {
        const autocomplete = new google.maps.places.Autocomplete(input, {
            fields: ['name', 'formatted_address', 'geometry'],
            bounds: new google.maps.LatLngBounds(
                new google.maps.LatLng(1.80, 45.05),
                new google.maps.LatLng(2.25, 45.55)
            ),
            strictBounds: false
        });

        autocomplete.addListener('place_changed', () => {
            const knownPlace = getKnownMapPlace(input.value);
            if (knownPlace) {
                moveToPlace(
                    knownPlace.lat,
                    knownPlace.lng,
                    knownPlace.title,
                    knownPlace.subtitle || ''
                );
                return;
            }

            const place = autocomplete.getPlace();
            if (!place.geometry || !place.geometry.location) {
                searchPlace();
                return;
            }

            moveToPlace(
                place.geometry.location.lat(),
                place.geometry.location.lng(),
                place.name || input.value,
                place.formatted_address || ''
            );
        });
    } else {
        setStatus('Google Maps ready');
    }

    if (button) button.addEventListener('click', searchPlace);
    if (input) {
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                searchPlace();
            }
        });
    }

    if (school.latitude && school.longitude) {
        const schoolMarker = new google.maps.Marker({
            map,
            position: { lat: parseFloat(school.latitude), lng: parseFloat(school.longitude) },
            title: school.name || 'School Location',
            icon: icon('https://cdn-icons-png.flaticon.com/512/807/807481.png', 38)
        });
        popup(`<strong>${school.name || 'School Location'}</strong>`, schoolMarker);
    }

    function renderGoogleGeofences() {
        geofenceShapes.forEach(shape => shape.setMap(null));
        geofenceShapes.length = 0;

        fetch('/buruujbus/api/geofences.php')
            .then(res => res.json())
            .then(data => {
                if (!data.success) return;
                data.geofences.forEach(geofence => {
                    const points = (geofence.geometry && geofence.geometry.points) || [];
                    const path = points.map(point => ({ lat: parseFloat(point.lat), lng: parseFloat(point.lng) }));
                    if (!path.length) return;

                    const options = {
                        map,
                        strokeColor: geofence.color || '#1e3a8a',
                        strokeWeight: 4,
                        strokeOpacity: 0.95,
                        fillColor: geofence.color || '#1e3a8a',
                        fillOpacity: 0.16
                    };

                    const shape = geofence.type === 'route'
                        ? new google.maps.Polyline({ ...options, path })
                        : new google.maps.Polygon({ ...options, paths: path });
                    geofenceShapes.push(shape);
                });
            })
            .catch(err => console.error('Error loading Google geofences:', err));
    }

    if (google.maps.drawing) {
        const drawingManager = new google.maps.drawing.DrawingManager({
            drawingMode: null,
            drawingControl: true,
            drawingControlOptions: {
                position: google.maps.ControlPosition.LEFT_TOP,
                drawingModes: ['polyline', 'polygon', 'rectangle']
            },
            polylineOptions: { strokeColor: '#1e3a8a', strokeWeight: 4 },
            polygonOptions: { strokeColor: '#1e3a8a', fillColor: '#1e3a8a', fillOpacity: 0.16, strokeWeight: 4 },
            rectangleOptions: { strokeColor: '#1e3a8a', fillColor: '#1e3a8a', fillOpacity: 0.16, strokeWeight: 4 }
        });
        drawingManager.setMap(map);

        google.maps.event.addListener(drawingManager, 'overlaycomplete', event => {
            drawingManager.setDrawingMode(null);
            const form = document.getElementById('geofence-form');
            if (!form) return;
            form.style.display = 'block';
            form.dataset.layerType = event.type === 'polyline' ? 'route' : 'zone';
            form._googleOverlay = event.overlay;
            setText('geofence-type-label', event.type === 'polyline' ? 'Allowed Route' : 'Operational Zone');
        });
    }

    const saveBtn = document.getElementById('save-geofence-btn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            const form = document.getElementById('geofence-form');
            if (!form || !form._googleOverlay) return;

            let points = [];
            if (form._googleOverlay instanceof google.maps.Rectangle) {
                const bounds = form._googleOverlay.getBounds();
                const ne = bounds.getNorthEast();
                const sw = bounds.getSouthWest();
                points = [
                    { lat: ne.lat(), lng: sw.lng() },
                    { lat: ne.lat(), lng: ne.lng() },
                    { lat: sw.lat(), lng: ne.lng() },
                    { lat: sw.lat(), lng: sw.lng() }
                ];
            } else {
                const path = form._googleOverlay.getPath();
                for (let i = 0; i < path.getLength(); i++) {
                    const point = path.getAt(i);
                    points.push({ lat: point.lat(), lng: point.lng() });
                }
            }

            fetch('/buruujbus/api/geofences.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'save',
                    name: document.getElementById('geofence-name').value || 'Approved Route',
                    bus_id: document.getElementById('geofence-bus-id').value || null,
                    type: form.dataset.layerType,
                    points,
                    buffer_meters: document.getElementById('geofence-buffer').value || 120,
                    speed_limit_kmh: document.getElementById('geofence-speed').value || 60,
                    stop_threshold_minutes: document.getElementById('geofence-stop').value || 5,
                    color: document.getElementById('geofence-color').value || '#1e3a8a'
                })
            })
                .then(res => res.json())
                .then(data => {
                    setHtml('geofence-save-status', data.success ? trackingBadge('Saved') : trackingBadge(data.message || 'Error'));
                    if (data.success) {
                        form._googleOverlay.setMap(null);
                        form._googleOverlay = null;
                        form.style.display = 'none';
                        renderGoogleGeofences();
                    }
                })
                .catch(err => {
                    console.error('Error saving Google geofence:', err);
                    setHtml('geofence-save-status', trackingBadge('Error'));
                });
        });
    }

    fetch('/buruujbus/api/get_locations.php?type=students')
        .then(res => res.json())
        .then(students => {
            students.forEach(student => {
                if (student.pickup_lat && student.pickup_lng) {
                    const marker = new google.maps.Marker({
                        map,
                        position: { lat: parseFloat(student.pickup_lat), lng: parseFloat(student.pickup_lng) },
                        title: student.full_name,
                        icon: icon('https://cdn-icons-png.flaticon.com/512/2940/2940653.png', 34)
                    });
                    popup(`<strong>Pickup:</strong> ${student.full_name}<br><strong>Bus:</strong> ${student.bus_name || 'Unassigned'}<br><strong>Class:</strong> ${student.class}`, marker);
                }
            });
        })
        .catch(err => console.error('Error fetching Google student locations:', err));

    function updateTelemetryPanel(buses) {
        const list = document.getElementById('tracking-bus-list');
        if (!list) return;

        if (!buses.length) {
            list.innerHTML = '<div class="tracking-empty">No live bus coordinates yet.</div>';
            return;
        }

        list.innerHTML = buses.map(bus => `
            <button class="tracking-row" data-bus-id="${bus.bus_id}">
                <span>
                    <strong>${bus.bus_name}</strong>
                    <small>${bus.plate_number} | ${bus.driver_name || 'No driver'}</small>
                </span>
                <span>
                    ${trackingBadge(bus.tracking_status)}
                    <small>${Number(bus.speed_kmh || 0).toFixed(1)} KM/H</small>
                </span>
            </button>
        `).join('');

        list.querySelectorAll('.tracking-row').forEach(row => {
            row.addEventListener('click', () => {
                const marker = busMarkers[row.dataset.busId];
                if (marker) {
                    map.setCenter(marker.getPosition());
                    map.setZoom(17);
                    google.maps.event.trigger(marker, 'click');
                }
            });
        });
    }

    function drawRouteHistory(bus) {
        if (!bus.trip_id) return;
        fetch(`/buruujbus/api/get_locations.php?type=route_history&trip_id=${bus.trip_id}`)
            .then(res => res.json())
            .then(points => {
                const path = points.map(point => ({ lat: parseFloat(point.latitude), lng: parseFloat(point.longitude) }));
                if (!path.length) return;

                if (routeLines[bus.bus_id]) {
                    routeLines[bus.bus_id].setPath(path);
                } else {
                    routeLines[bus.bus_id] = new google.maps.Polyline({
                        map,
                        path,
                        strokeColor: '#eab308',
                        strokeWeight: 4,
                        strokeOpacity: 0.9
                    });
                }
            })
            .catch(err => console.error('Error fetching Google route history:', err));
    }

    function updateBusLocations() {
        fetch('/buruujbus/api/get_locations.php?type=buses')
            .then(res => res.json())
            .then(buses => {
                updateTelemetryPanel(buses);
                buses.forEach(bus => {
                    if (!bus.latitude || !bus.longitude) return;
                    const position = { lat: parseFloat(bus.latitude), lng: parseFloat(bus.longitude) };
                    const popupContent = `
                        <strong>${bus.bus_name}</strong><br>
                        Plate: ${bus.plate_number}<br>
                        Driver: ${bus.driver_name || 'N/A'}<br>
                        Speed: ${Number(bus.speed_kmh || 0).toFixed(1)} KM/H<br>
                        Status: ${bus.tracking_status}<br>
                        Geofence: ${bus.geofence_status}<br>
                        Distance: ${Number(bus.distance_traveled_km || 0).toFixed(2)} KM<br>
                        Trip Duration: ${formatDuration(bus.trip_duration_seconds)}<br>
                        Coordinates: ${position.lat.toFixed(6)}, ${position.lng.toFixed(6)}<br>
                        Last Update: ${bus.last_updated || 'N/A'}
                    `;

                    if (busMarkers[bus.bus_id]) {
                        busMarkers[bus.bus_id].setPosition(position);
                        busMarkers[bus.bus_id]._info.setContent(popupContent);
                    } else {
                        const marker = new google.maps.Marker({
                            map,
                            position,
                            title: bus.bus_name,
                            icon: icon('https://cdn-icons-png.flaticon.com/512/3448/3448339.png', 38)
                        });
                        marker._info = popup(popupContent, marker);
                        busMarkers[bus.bus_id] = marker;
                    }

                    drawRouteHistory(bus);
                });
            })
            .catch(err => console.error('Error fetching Google bus locations:', err));
    }

    function updateAlerts() {
        const list = document.getElementById('tracking-alert-list');
        if (!list) return;

        fetch('/buruujbus/api/get_locations.php?type=alerts')
            .then(res => res.json())
            .then(alerts => {
                list.innerHTML = alerts.length ? alerts.map(alert => `
                    <li>
                        <strong>${alert.event_type}</strong>
                        <span>${alert.bus_name} ${alert.plate_number} - ${alert.message}</span>
                        <small>${alert.created_at}</small>
                    </li>
                `).join('') : '<li class="tracking-empty">No tracking alerts yet.</li>';
            })
            .catch(err => console.error('Error fetching Google tracking alerts:', err));
    }

    renderGoogleGeofences();
    updateBusLocations();
    updateAlerts();
    setInterval(updateBusLocations, 5000);
    setInterval(updateAlerts, 15000);
    setStatus('Google Maps ready');
    return true;
}

function renderGeofences(map, layerGroup, busId) {
    if (!layerGroup) return Promise.resolve();
    layerGroup.clearLayers();

    const query = busId ? `?bus_id=${encodeURIComponent(busId)}` : '';
    return fetch(`/buruujbus/api/geofences.php${query}`)
        .then(res => res.json())
        .then(data => {
            if (!data.success) return;
            data.geofences.forEach(geofence => {
                const points = (geofence.geometry && geofence.geometry.points) || [];
                if (!points.length) return;
                const latLngs = points.map(point => [point.lat, point.lng]);
                const options = { color: geofence.color || '#1e3a8a', weight: 4, fillOpacity: 0.12 };
                const layer = geofence.type === 'route'
                    ? L.polyline(latLngs, options)
                    : L.polygon(latLngs, options);
                layer.bindPopup(`<strong>${geofence.name}</strong><br>${geofence.type === 'route' ? 'Allowed route' : 'Allowed zone'}<br>Speed limit: ${geofence.speed_limit_kmh} KM/H`);
                layerGroup.addLayer(layer);
            });
        })
        .catch(err => console.error('Error loading geofences:', err));
}

function initAdminMap(containerId) {
    const mapContainer = document.getElementById(containerId);
    if (!mapContainer) return;

    if (window.BURUUG_GOOGLE_MAPS_ENABLED && initGoogleAdminMap(containerId)) {
        return;
    }

    const map = L.map(containerId).setView(getSchoolLatLng(), 14);
    initLeafletLayerControl(map, containerId);
    initLeafletLocateControl(map, containerId);
    initMapSearch(map, containerId);
    addSchoolMarker(map);

    const drawnItems = new L.FeatureGroup();
    const geofenceLayer = new L.FeatureGroup();
    map.addLayer(drawnItems);
    map.addLayer(geofenceLayer);

    if (L.Control.Draw) {
        map.addControl(new L.Control.Draw({
            draw: {
                marker: false,
                circle: false,
                circlemarker: false,
                rectangle: true,
                polygon: true,
                polyline: true
            },
            edit: { featureGroup: drawnItems }
        }));

        map.on(L.Draw.Event.CREATED, function(event) {
            drawnItems.clearLayers();
            drawnItems.addLayer(event.layer);
            const type = event.layerType === 'polyline' ? 'route' : 'zone';
            openGeofenceForm(event.layer, type);
        });
    }

    let busMarkers = {};
    let routeLines = {};

    renderGeofences(map, geofenceLayer);

    fetch('/buruujbus/api/get_locations.php?type=students')
        .then(res => res.json())
        .then(students => {
            students.forEach(student => {
                if (!student.pickup_lat || !student.pickup_lng) return;
                L.marker([parseFloat(student.pickup_lat), parseFloat(student.pickup_lng)], { icon: mapIcons.student })
                    .addTo(map)
                    .bindPopup(`<strong>Pickup:</strong> ${student.full_name}<br><strong>Bus:</strong> ${student.bus_name || 'Unassigned'}<br><strong>Class:</strong> ${student.class}`);

                if (student.dropoff_lat && student.dropoff_lng) {
                    L.marker([parseFloat(student.dropoff_lat), parseFloat(student.dropoff_lng)], { icon: mapIcons.school })
                        .addTo(map)
                        .bindPopup(`<strong>Drop-off:</strong> ${student.full_name}`);
                }
            });
        })
        .catch(err => console.error('Error fetching student locations:', err));

    function updateTelemetryPanel(buses) {
        const list = document.getElementById('tracking-bus-list');
        if (!list) return;

        if (!buses.length) {
            list.innerHTML = '<div class="tracking-empty">No live bus coordinates yet.</div>';
            return;
        }

        list.innerHTML = buses.map(bus => `
            <button class="tracking-row" data-bus-id="${bus.bus_id}">
                <span>
                    <strong>${bus.bus_name}</strong>
                    <small>${bus.plate_number} | ${bus.driver_name || 'No driver'}</small>
                </span>
                <span>
                    ${trackingBadge(bus.tracking_status)}
                    <small>${Number(bus.speed_kmh || 0).toFixed(1)} KM/H</small>
                </span>
            </button>
        `).join('');

        list.querySelectorAll('.tracking-row').forEach(row => {
            row.addEventListener('click', () => {
                const marker = busMarkers[row.dataset.busId];
                if (marker) {
                    map.setView(marker.getLatLng(), 16);
                    marker.openPopup();
                }
            });
        });
    }

    function drawRouteHistory(bus) {
        if (!bus.trip_id) return;
        fetch(`/buruujbus/api/get_locations.php?type=route_history&trip_id=${bus.trip_id}`)
            .then(res => res.json())
            .then(points => {
                const latLngs = points.map(point => [parseFloat(point.latitude), parseFloat(point.longitude)]);
                if (!latLngs.length) return;
                if (routeLines[bus.bus_id]) {
                    routeLines[bus.bus_id].setLatLngs(latLngs);
                } else {
                    routeLines[bus.bus_id] = L.polyline(latLngs, { color: '#eab308', weight: 4, opacity: 0.8 }).addTo(map);
                }
            })
            .catch(err => console.error('Error fetching route history:', err));
    }

    function updateBusLocations() {
        fetch('/buruujbus/api/get_locations.php?type=buses')
            .then(res => res.json())
            .then(buses => {
                updateTelemetryPanel(buses);
                buses.forEach(bus => {
                    if (!bus.latitude || !bus.longitude) return;
                    const lat = parseFloat(bus.latitude);
                    const lng = parseFloat(bus.longitude);
                    const popup = `
                        <strong>${bus.bus_name}</strong><br>
                        Plate: ${bus.plate_number}<br>
                        Driver: ${bus.driver_name || 'N/A'}<br>
                        Speed: ${Number(bus.speed_kmh || 0).toFixed(1)} KM/H<br>
                        Status: ${bus.tracking_status}<br>
                        Geofence: ${bus.geofence_status}<br>
                        Distance: ${Number(bus.distance_traveled_km || 0).toFixed(2)} KM<br>
                        Trip Duration: ${formatDuration(bus.trip_duration_seconds)}<br>
                        Coordinates: ${lat.toFixed(6)}, ${lng.toFixed(6)}<br>
                        Last Update: ${bus.last_updated || 'N/A'}
                    `;

                    if (busMarkers[bus.bus_id]) {
                        busMarkers[bus.bus_id].setLatLng([lat, lng]);
                        busMarkers[bus.bus_id].getPopup().setContent(popup);
                    } else {
                        busMarkers[bus.bus_id] = L.marker([lat, lng], { icon: mapIcons.bus }).addTo(map).bindPopup(popup);
                    }

                    drawRouteHistory(bus);
                });
            })
            .catch(err => console.error('Error fetching bus locations:', err));
    }

    function updateAlerts() {
        const list = document.getElementById('tracking-alert-list');
        if (!list) return;

        fetch('/buruujbus/api/get_locations.php?type=alerts')
            .then(res => res.json())
            .then(alerts => {
                list.innerHTML = alerts.length ? alerts.map(alert => `
                    <li>
                        <strong>${alert.event_type}</strong>
                        <span>${alert.bus_name} ${alert.plate_number} - ${alert.message}</span>
                        <small>${alert.created_at}</small>
                    </li>
                `).join('') : '<li class="tracking-empty">No tracking alerts yet.</li>';
            })
            .catch(err => console.error('Error fetching tracking alerts:', err));
    }

    function openGeofenceForm(layer, type) {
        const panel = document.getElementById('geofence-form');
        if (!panel) return;
        panel.style.display = 'block';
        panel.dataset.layerType = type;
        panel._layer = layer;
        setText('geofence-type-label', type === 'route' ? 'Allowed Route' : 'Operational Zone');
    }

    const saveBtn = document.getElementById('save-geofence-btn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            const form = document.getElementById('geofence-form');
            if (!form || !form._layer) return;

            const rawLatLngs = form._layer.getLatLngs();
            const latLngs = form.dataset.layerType === 'route' ? rawLatLngs : rawLatLngs[0];
            const points = latLngs.map(point => ({ lat: point.lat, lng: point.lng }));

            fetch('/buruujbus/api/geofences.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'save',
                    name: document.getElementById('geofence-name').value || 'Approved Route',
                    bus_id: document.getElementById('geofence-bus-id').value || null,
                    type: form.dataset.layerType,
                    points,
                    buffer_meters: document.getElementById('geofence-buffer').value || 120,
                    speed_limit_kmh: document.getElementById('geofence-speed').value || 60,
                    stop_threshold_minutes: document.getElementById('geofence-stop').value || 5,
                    color: document.getElementById('geofence-color').value || '#1e3a8a'
                })
            })
                .then(res => res.json())
                .then(data => {
                    setHtml('geofence-save-status', data.success ? trackingBadge('Saved') : trackingBadge(data.message || 'Error'));
                    if (data.success) {
                        drawnItems.clearLayers();
                        form.style.display = 'none';
                        renderGeofences(map, geofenceLayer);
                    }
                })
                .catch(err => {
                    console.error('Error saving geofence:', err);
                    setHtml('geofence-save-status', trackingBadge('Error'));
                });
        });
    }

    updateBusLocations();
    updateAlerts();
    setInterval(updateBusLocations, 5000);
    setInterval(updateAlerts, 15000);
}

function initStudentMap(containerId, pickupLat, pickupLng, dropoffLat, dropoffLng, busId) {
    const mapContainer = document.getElementById(containerId);
    if (!mapContainer) return;

    pickupLat = parseFloat(pickupLat);
    pickupLng = parseFloat(pickupLng);

    const map = L.map(containerId).setView([pickupLat, pickupLng], 14);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    L.marker([pickupLat, pickupLng], { icon: mapIcons.student }).addTo(map).bindPopup('<strong>Your Pickup Location</strong>').openPopup();
    addSchoolMarker(map);

    if (dropoffLat && dropoffLng) {
        L.marker([parseFloat(dropoffLat), parseFloat(dropoffLng)], { icon: mapIcons.school }).addTo(map).bindPopup('<strong>School Location</strong>');
    }

    const geofenceLayer = new L.FeatureGroup().addTo(map);
    renderGeofences(map, geofenceLayer, busId);

    let busMarker = null;
    function pollAssignedBus() {
        if (!busId) return;
        fetch(`/buruujbus/api/get_locations.php?bus_id=${busId}`)
            .then(res => res.json())
            .then(data => {
                if (!data || !data.latitude || !data.longitude) return;
                const lat = parseFloat(data.latitude);
                const lng = parseFloat(data.longitude);
                const popup = `<strong>Your School Bus</strong><br>Status: ${data.tracking_status}<br>Speed: ${Number(data.speed_kmh || 0).toFixed(1)} KM/H<br>Last update: ${data.last_updated}`;
                if (busMarker) {
                    busMarker.setLatLng([lat, lng]);
                    busMarker.getPopup().setContent(popup);
                } else {
                    busMarker = L.marker([lat, lng], { icon: mapIcons.bus }).addTo(map).bindPopup(popup);
                }
            })
            .catch(err => console.error('Error fetching assigned bus location:', err));
    }

    pollAssignedBus();
    setInterval(pollAssignedBus, 5000);
}

let watchId = null;
function initDriverTracking(busId, startBtnId, stopBtnId, statusTextId) {
    const startBtn = document.getElementById(startBtnId);
    const stopBtn = document.getElementById(stopBtnId);
    const statusText = document.getElementById(statusTextId);
    if (!startBtn || !stopBtn || !statusText) return;

    if (!navigator.geolocation) {
        statusText.innerHTML = '<span class="status-badge inactive">Geolocation not supported</span>';
        startBtn.disabled = true;
        return;
    }

    const map = L.map('driver-map').setView(getSchoolLatLng(), 14);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);
    addSchoolMarker(map);

    const geofenceLayer = new L.FeatureGroup().addTo(map);
    renderGeofences(map, geofenceLayer, busId);

    let driverMarker = null;

    (window.driverAssignedStops || []).forEach(stop => {
        if (stop.pickup_lat && stop.pickup_lng) {
            L.marker([parseFloat(stop.pickup_lat), parseFloat(stop.pickup_lng)], { icon: mapIcons.student })
                .addTo(map)
                .bindPopup(`<strong>Pickup:</strong> ${stop.name}`);
        }

        if (stop.dropoff_lat && stop.dropoff_lng) {
            L.marker([parseFloat(stop.dropoff_lat), parseFloat(stop.dropoff_lng)], { icon: mapIcons.school })
                .addTo(map)
                .bindPopup(`<strong>Drop-off:</strong> ${stop.name}`);
        }
    });

    function updateDriverUi(data) {
        if (!data) return;
        setText('driver-speed', `${Number(data.speed_kmh || 0).toFixed(1)} KM/H`);
        setText('driver-distance', `${Number(data.distance_traveled_km || 0).toFixed(2)} KM`);
        setText('driver-geofence', data.geofence_status || 'No Geofence');
        setText('driver-last-update', data.last_updated || 'Waiting...');
        if (data.tracking_status) statusText.innerHTML = trackingBadge(data.tracking_status);
    }

    function pollDriverStatus() {
        fetch(`/buruujbus/api/get_locations.php?bus_id=${busId}`)
            .then(res => res.json())
            .then(updateDriverUi)
            .catch(err => console.error('Error polling driver telemetry:', err));
    }

    function sendTripAction(action, position) {
        const coords = position ? position.coords : {};
        return fetch('/buruujbus/api/trip.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action,
                bus_id: busId,
                latitude: coords.latitude || null,
                longitude: coords.longitude || null
            })
        }).then(res => res.json());
    }

    function startWatching() {
        watchId = navigator.geolocation.watchPosition(
            position => {
                const lat = position.coords.latitude;
                const lng = position.coords.longitude;
                const speedKmh = position.coords.speed !== null ? position.coords.speed * 3.6 : 0;
                const direction = position.coords.heading !== null ? position.coords.heading : null;

                map.setView([lat, lng], 15);
                if (driverMarker) {
                    driverMarker.setLatLng([lat, lng]);
                } else {
                    driverMarker = L.marker([lat, lng], { icon: mapIcons.bus }).addTo(map).bindPopup('Your live bus position');
                }

                fetch('/buruujbus/api/update_location.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ bus_id: busId, latitude: lat, longitude: lng, speed_kmh: speedKmh, direction })
                })
                    .then(res => res.json())
                    .then(data => {
                        if (!data.success) {
                            statusText.innerHTML = `<span class="status-badge inactive">${data.message}</span>`;
                            return;
                        }
                        statusText.innerHTML = trackingBadge(data.status);
                        setText('driver-speed', `${Number(speedKmh || 0).toFixed(1)} KM/H`);
                        setText('driver-distance', `${Number(data.distance_traveled_km || 0).toFixed(2)} KM`);
                        setText('driver-geofence', data.geofence_status);
                        setText('driver-last-update', new Date().toLocaleTimeString());
                    })
                    .catch(err => console.error('API transmission failure:', err));
            },
            error => {
                console.error('GPS Error:', error);
                statusText.innerHTML = `<span class="status-badge inactive">GPS Error: ${error.message}</span>`;
            },
            { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 }
        );
    }

    startBtn.addEventListener('click', function() {
        navigator.geolocation.getCurrentPosition(position => {
            sendTripAction('start', position).then(data => {
                if (!data.success) {
                    statusText.innerHTML = `<span class="status-badge inactive">${data.message}</span>`;
                    return;
                }
                statusText.innerHTML = '<span class="status-badge active">Trip Active</span>';
                startBtn.style.display = 'none';
                stopBtn.style.display = 'inline-flex';
                startWatching();
            });
        }, error => {
            statusText.innerHTML = `<span class="status-badge inactive">GPS Error: ${error.message}</span>`;
        });
    });

    stopBtn.addEventListener('click', function() {
        if (watchId) {
            navigator.geolocation.clearWatch(watchId);
            watchId = null;
        }

        navigator.geolocation.getCurrentPosition(position => {
            sendTripAction('end', position).then(() => {
                statusText.innerHTML = '<span class="status-badge inactive">Off Trip</span>';
                stopBtn.style.display = 'none';
                startBtn.style.display = 'inline-flex';
                pollDriverStatus();
            });
        }, () => {
            sendTripAction('end').then(() => {
                statusText.innerHTML = '<span class="status-badge inactive">Off Trip</span>';
                stopBtn.style.display = 'none';
                startBtn.style.display = 'inline-flex';
            });
        });
    });

    fetch(`/buruujbus/api/trip.php?action=status&bus_id=${busId}`)
        .then(res => res.json())
        .then(data => {
            if (data.success && data.trip) {
                startBtn.style.display = 'none';
                stopBtn.style.display = 'inline-flex';
                statusText.innerHTML = '<span class="status-badge active">Trip Active</span>';
                startWatching();
            } else {
                statusText.innerHTML = '<span class="status-badge inactive">Off Trip</span>';
            }
            pollDriverStatus();
        })
        .catch(err => console.error('Error checking trip status:', err));

    setInterval(pollDriverStatus, 5000);
}
