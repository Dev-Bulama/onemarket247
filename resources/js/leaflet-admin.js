// Bundled via Vite instead of a cdnjs <script> tag (BUG-003/BUG-006's
// cdnjs-CDN anti-pattern, found again on the live-location-tracking admin
// page) — resources/views/filament/pages/live-location-tracking.blade.php's
// own inline script expects a global `L`, exactly like the plain <script>
// tag it replaces.
// Leaflet's ESM build has no default export, only named ones — import the
// namespace directly so it matches what leaflet.markercluster itself
// imports. leaflet.markercluster v2's ESM build also dropped the old
// UMD-era side effect of attaching itself onto a global L — it exports
// MarkerClusterGroup directly instead, so it's attached here by hand to
// keep the inline L.markerClusterGroup() call in
// live-location-tracking.blade.php unchanged.
import * as LeafletNS from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { MarkerClusterGroup } from 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';

// ES module namespace objects are read-only, so build a plain mutable
// copy before adding MarkerClusterGroup onto it.
const L = { ...LeafletNS };
L.MarkerClusterGroup = MarkerClusterGroup;
L.markerClusterGroup = (options) => new MarkerClusterGroup(options);

window.L = L;
