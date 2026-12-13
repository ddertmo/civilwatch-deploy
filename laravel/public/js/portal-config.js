/**
 * CivilWatch — Portal Configuration
 * ──────────────────────────────────
 * Centralised source of truth for all three login portals.
 * Edit names, colors, logos, and footer text here without
 * touching the login page HTML or other JavaScript files.
 *
 * Image paths are relative to the web root (public/).
 */

const PORTAL_CONFIG = {

  superAdmin: {
    id:          'superAdmin',
    name:        'SUPER ADMIN',
    title:       'CIVILWATCH',
    subtitle:    'SUPER ADMIN PORTAL',
    logo:        '/img/CVlogo.jpg',
    color:       '#1855B8',
    colorDark:   '#1344B5',
    colorLight:  '#EEF3FF',
    colorShadow: 'rgba(24, 85, 184, 0.35)',
    footer:      'City Government of Digos',
    icon:        'shield',
    tooltipFull: 'Super Admin — CivilWatch',
  },

  ceo: {
    id:          'ceo',
    name:        'CEO',
    title:       'CIVILWATCH',
    subtitle:    'City Engineering Office',
    logo:        '/img/CEO.png',
    color:       '#B83225',
    colorDark:   '#9A2A1E',
    colorLight:  '#FFF0EE',
    colorShadow: 'rgba(184, 50, 37, 0.35)',
    footer:      'City Engineering Office',
    icon:        'apartment',
    tooltipFull: 'CEO — City Engineering Office',
  },

  cenro: {
    id:          'cenro',
    name:        'CENRO',
    title:       'CIVILWATCH',
    subtitle:    'City Environment and Natural Resources Office',
    logo:        '/img/CENRO.jpg',
    color:       '#138B52',
    colorDark:   '#0F7043',
    colorLight:  '#EDFAF3',
    colorShadow: 'rgba(19, 139, 82, 0.35)',
    footer:      'City Environment and Natural Resources Office',
    icon:        'eco',
    tooltipFull: 'CENRO — City Environment and Natural Resources Office',
  },

};

/** Order in which portals appear in the selector. */
const PORTAL_ORDER = ['superAdmin', 'ceo', 'cenro'];

/** Role → redirect map (backend confirms the role; this only redirects). */
const ROLE_REDIRECTS = {
  super_admin: 'dashboard.html',
  ceo:         'offices/ceo/dashboard.html',
  cenro:       'offices/cenro/dashboard.html',
};

/** Role → human-readable title stored in localStorage. */
const ROLE_TITLES = {
  super_admin: 'Super Admin',
  ceo:         'City Engineering Officer',
  cenro:       'CENRO Administrator',
};
