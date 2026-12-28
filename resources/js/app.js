import './theme';
import '../css/theme.css';
import './bootstrap';
import './cali-comunas';
import './geo-address-picker';
import { companyLogoField } from './company-logo-field';
import { employeeFichaForm } from './employee-ficha-form';
import { createCompanyForm } from './create-company-form';
import { planPicker } from './plan-picker';
import { commercialQuoteForm } from './commercial-quote-form';
import { quotaExpand } from './quota-expand';
import { planCard, planCart, planCartBadge, planForm, planHelp, planSummary } from './plan-cart';
import { firstAdminAccess } from './first-admin-access';
import { installationAreaFields } from './colombian-area';
import { installationSiteForm } from './installation-site-form';
import { observatoryBoard, obsDateRange } from './observatory-board';
import { observatoryIntake, observatoryPhotos } from './observatory-intake';
import { slideMoto } from './moto-motion';
import { observatoryMap } from './observatory-map';
import { postEmployeePicker } from './post-employee-picker';
import { employeeReassignForm } from './employee-reassign-form';
import { supervisionPeriodPicker } from './supervision-period';
import { supervisionFilters } from './supervision-filters';
import { observatoryFilters } from './observatory-filters';
import { filterPicker } from './filter-picker';
import { installationsBoard } from './installations-board';
import { zoneAssigner } from './zone-assigner';
import { settingsHub } from './settings-hub';
import { shiftZones } from './shift-zones';
import { createClusterer, CLUSTER_TONES } from './map-cluster';
import { dropSvg, dropIcon, numberDropIcon, GLYPHS, MAP_STYLES } from './map-pins';
import { installMapShare, shareButton, createCornerCard } from './map-share';
import { authorizationValidityPicker } from './authorization-validity';
import { panelSidebar } from './panel-sidebar';
import { fleetRegistry } from './fleet-registry';
import { usersDirectory } from './users-directory';
import { opsLiveAlerts } from './ops-live-alerts';
import { deviceChangeAlerts } from './device-change-alerts';
import { geoRequestAlerts } from './geo-request-alerts';
import { opsLiveSurface, opsLivePage, sigBoardLive, companyDashboardLive } from './ops-live-surface';

window.zentraSlideMoto = slideMoto;
import './employee-document-indexer';
import './sheet-modal';

import { initFormFeedback } from './form-feedback';
import Alpine from 'alpinejs';

window.Alpine = Alpine;
// Mapas con script en línea (Supervisión, Mi empresa, Plataforma) usan las mismas gotas y agrupación.
window.ZentraMaps = { createClusterer, CLUSTER_TONES, dropSvg, dropIcon, numberDropIcon, GLYPHS, MAP_STYLES, shareButton, createCornerCard };
installMapShare();
Alpine.data('panelSidebar', panelSidebar);
Alpine.data('fleetRegistry', fleetRegistry);
Alpine.data('usersDirectory', usersDirectory);
Alpine.data('opsLiveAlerts', opsLiveAlerts);
Alpine.data('deviceChangeAlerts', deviceChangeAlerts);
Alpine.data('geoRequestAlerts', geoRequestAlerts);
Alpine.data('opsLiveSurface', opsLiveSurface);
Alpine.data('opsLivePage', opsLivePage);
Alpine.data('sigBoardLive', sigBoardLive);
Alpine.data('companyDashboardLive', companyDashboardLive);
Alpine.data('companyLogoField', companyLogoField);
Alpine.data('employeeFichaForm', employeeFichaForm);
Alpine.data('createCompanyForm', createCompanyForm);
Alpine.data('planPicker', planPicker);
Alpine.data('commercialQuoteForm', commercialQuoteForm);
Alpine.data('planCard', planCard);
Alpine.data('planCart', planCart);
Alpine.data('planCartBadge', planCartBadge);
Alpine.data('planSummary', planSummary);
Alpine.data('planHelp', planHelp);
Alpine.data('planForm', planForm);
Alpine.data('quotaExpand', quotaExpand);
Alpine.data('firstAdminAccess', firstAdminAccess);
Alpine.data('installationAreaFields', installationAreaFields);
Alpine.data('installationSiteForm', installationSiteForm);
Alpine.data('observatoryBoard', observatoryBoard);
Alpine.data('obsDateRange', obsDateRange);
Alpine.data('observatoryIntake', observatoryIntake);
Alpine.data('observatoryPhotos', observatoryPhotos);
Alpine.data('observatoryMap', observatoryMap);
Alpine.data('postEmployeePicker', postEmployeePicker);
Alpine.data('employeeReassignForm', employeeReassignForm);
Alpine.data('supervisionPeriodPicker', supervisionPeriodPicker);
Alpine.data('supervisionFilters', supervisionFilters);
Alpine.data('observatoryFilters', observatoryFilters);
Alpine.data('filterPicker', filterPicker);
Alpine.data('installationsBoard', installationsBoard);
Alpine.data('zoneAssigner', zoneAssigner);
Alpine.data('settingsHub', settingsHub);
Alpine.data('shiftZones', shiftZones);
Alpine.data('authorizationValidityPicker', authorizationValidityPicker);

document.addEventListener('alpine:init', () => {
    Alpine.store('opsNotices', { open: false, items: [] });
});

if (document.getElementById('obs-risk-cylinder-meta') || document.querySelector('.obs-origins')) {
    window.whenEcharts = import('./echarts');
}

Alpine.start();
initFormFeedback();
