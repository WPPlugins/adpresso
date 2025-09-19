/******/ (() => { // webpackBootstrap
/******/ 	"use strict";
/******/ 	var __webpack_modules__ = ({

/***/ "./admin/assets/app/src/App.js":
/*!*************************************!*\
  !*** ./admin/assets/app/src/App.js ***!
  \*************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/element */ "@wordpress/element");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_element__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_2__);
/* harmony import */ var _AppHeader__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./AppHeader */ "./admin/assets/app/src/AppHeader.js");
/* harmony import */ var _TabNavigation__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ./TabNavigation */ "./admin/assets/app/src/TabNavigation.js");
/* harmony import */ var _FilterBar__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./FilterBar */ "./admin/assets/app/src/FilterBar.js");
/* harmony import */ var _DataTable__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! ./DataTable */ "./admin/assets/app/src/DataTable.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__);
/**
 * AdPresso - Main <App /> Component
 * =================================
 *
 * This is the root component of the React application. It manages the main state
 * and renders the primary layout.
 *
 * UPDATED: Implements a "stale-while-revalidate" UI for reloads.
 * Fixes the "load on scroll" logic to append items correctly.
 */

// Import React hooks for state and side effects.



// Import our child components.





// Get initial data localized from PHP

const localizedData = window.adpressoAdminData || {};
const {
  restUrl,
  apiNonce,
  initialCounts,
  uiConfig,
  logoUrl
} = {
  restUrl: '/wp-json/adpresso/v1/entities',
  apiNonce: '',
  initialCounts: {
    ads: 0,
    groups: 0,
    placements: 0
  },
  uiConfig: {
    columns: {},
    filters: {}
  },
  logoUrl: '',
  ...localizedData
};
const allColumnsConfig = uiConfig.columns || {};
console.log(allColumnsConfig);
const getInitialVisibleColumns = tab => {
  const columns = allColumnsConfig[tab] || [];
  const visibility = {};
  columns.forEach(col => {
    visibility[col.key] = col.defaultVisible;
  });
  return visibility;
};
const CACHE_PREFIX = 'adpresso_api_cache_';
const CACHE_EXPIRATION_MS = 5 * 60 * 1000;

// The main App component.
function App() {
  // --- STATE MANAGEMENT ---
  const [currentTab, setCurrentTab] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)('ads');
  const [items, setItems] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)([]);
  const [isLoading, setIsLoading] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(true); // For the very first page load
  const [isReloading, setIsReloading] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(false); // For reloads on filter/sort/tab change
  const [isFetchingMore, setIsFetchingMore] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(false); // For "load more" on scroll
  const [pagination, setPagination] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)({
    currentPage: 1,
    totalPages: 1,
    totalItems: 0
  });
  const [counts, setCounts] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(initialCounts);
  const [filters, setFilters] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)({});
  const [sorting, setSorting] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)({
    orderBy: 'date',
    order: 'desc'
  });
  const [searchTerm, setSearchTerm] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)('');
  const [visibleColumns, setVisibleColumns] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(getInitialVisibleColumns(currentTab));
  const [loadTime, setLoadTime] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(0);

  // --- REFS FOR INTERSECTION OBSERVER ---
  const observer = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useRef)();
  const loadMoreRef = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useCallback)(node => {
    if (isLoading || isReloading) {
      return;
    }
    if (observer.current) {
      observer.current.disconnect();
    }
    observer.current = new IntersectionObserver(entries => {
      if (entries[0].isIntersecting && pagination.currentPage < pagination.totalPages && !isFetchingMore) {
        setPagination(prev => ({
          ...prev,
          currentPage: prev.currentPage + 1
        }));
      }
    });
    if (node) {
      observer.current.observe(node);
    }
  }, [isLoading, isReloading, isFetchingMore, pagination]);

  // --- HANDLERS ---
  const handleSort = (newOrderBy, newOrder) => {
    setPagination(prev => ({
      ...prev,
      currentPage: 1
    }));
    setSorting({
      orderBy: newOrderBy,
      order: newOrder
    });
  };

  /**
   * NEW: Handles filter changes from the FilterPopover.
   * @param {string} filterKey - The key of the filter being changed (e.g., 'type').
   * @param {Array<string>} newValues - The new array of selected values for the filter.
   */
  const handleFilterChange = (filterKey, newValues) => {
    setPagination(prev => ({
      ...prev,
      currentPage: 1
    }));
    setFilters(prevFilters => {
      const newFilters = {
        ...prevFilters
      };
      if (newValues && newValues.length > 0) {
        newFilters[filterKey] = newValues;
      } else {
        delete newFilters[filterKey]; // Remove filter if no values are selected
      }
      return newFilters;
    });
  };
  const handleTabChange = newTab => {
    if (newTab === currentTab) {
      return;
    }

    // 1. Speichere den aktuellen Zustand des TABS, DEN WIR VERLASSEN
    const currentStateToSave = {
      filters,
      sorting,
      pagination,
      searchTerm,
      visibleColumns // Speichere auch die Spaltensichtbarkeit
    };
    try {
      sessionStorage.setItem(`adpresso_table_state_${currentTab}`, JSON.stringify(currentStateToSave));
    } catch (e) {
      console.warn('AdPresso: Could not save tab state to sessionStorage.', e);
    }

    // 2. Lade den Zustand für den NEUEN TAB (oder setze auf Default)
    let restoredState = null;
    try {
      const savedStateRaw = sessionStorage.getItem(`adpresso_table_state_${newTab}`);
      if (savedStateRaw) {
        restoredState = JSON.parse(savedStateRaw);
      }
    } catch (e) {
      console.warn(`AdPresso: Could not read or parse tab state for "${newTab}" from sessionStorage.`, e);
    }

    // Setze die States basierend auf dem wiederhergestellten oder dem Default-Zustand
    setFilters(restoredState?.filters || {});
    setSorting(restoredState?.sorting || {
      orderBy: 'date',
      order: 'desc'
    });
    // Wichtig: Setze die Paginierung auf Seite 1 zurück, wenn wir zu einem Tab zurückkehren,
    // um sicherzustellen, dass wir nicht auf einer leeren Seite landen.
    // Die volle Paginierung wiederherzustellen kann zu UX-Problemen führen.
    setPagination(prev => ({
      ...prev,
      currentPage: 1
    }));
    setSearchTerm(restoredState?.searchTerm || '');
    setVisibleColumns(restoredState?.visibleColumns || getInitialVisibleColumns(newTab));

    // Leere immer die Items, um einen neuen Datenabruf für den neuen Tab zu erzwingen
    setItems([]);

    // 3. Wechsle den Tab, was den useEffect für den Datenabruf auslöst
    setCurrentTab(newTab);
  };

  // --- DATA FETCHING EFFECT ---
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    const abortController = new AbortController();
    const {
      signal
    } = abortController;
    const fetchData = async () => {
      // Set the correct loading state
      if (pagination.currentPage > 1) {
        setIsFetchingMore(true);
      } else if (items.length > 0) {
        setIsReloading(true);
      } else {
        setIsLoading(true);
      }
      setLoadTime(0);
      const requestState = {
        currentTab,
        page: pagination.currentPage,
        filters,
        sorting,
        searchTerm
      };
      const cacheKey = CACHE_PREFIX + JSON.stringify(requestState);

      // Check cache first
      try {
        const cachedItemRaw = sessionStorage.getItem(cacheKey);
        if (cachedItemRaw) {
          const cachedItem = JSON.parse(cachedItemRaw);
          if (cachedItem.expires > Date.now()) {
            const startTime = performance.now();
            if (pagination.currentPage === 1) {
              setItems(cachedItem.data.items);
            } else {
              setItems(prevItems => [...prevItems, ...cachedItem.data.items]);
            }
            setPagination(prev => ({
              ...prev,
              totalItems: cachedItem.data.totalItems,
              totalPages: cachedItem.data.totalPages
            }));
            setIsLoading(false);
            setIsReloading(false);
            setIsFetchingMore(false);
            setLoadTime(performance.now() - startTime);
            return;
          }
        }
      } catch (e) {
        console.warn('AdPresso: Could not read from sessionStorage cache.', e);
      }

      // 3. Cache Miss: Proceed with fetching from the API
      const startTime = performance.now();
      console.log(filters);
      const params = new URLSearchParams({
        entity_type: currentTab,
        page: pagination.currentPage,
        per_page: 10,
        orderby: sorting.orderBy,
        order: sorting.order,
        s: searchTerm
      });

      // Add filters to the params.
      for (const [key, values] of Object.entries(filters)) {
        if (Array.isArray(values)) {
          values.forEach(value => {
            params.append(`filters[${key}][]`, value);
          });
        } else if (values) {
          params.append(`filters[${key}]`, values);
        }
      }
      try {
        const response = await fetch(`${restUrl}?${params.toString()}`, {
          signal,
          headers: {
            'X-WP-Nonce': apiNonce
          }
        });
        if (!response.ok) {
          throw new Error('Network response was not ok');
        }
        const totalItems = parseInt(response.headers.get('X-WP-Total') || '0', 10);
        const totalPages = parseInt(response.headers.get('X-WP-TotalPages') || '0', 10);
        setPagination(prev => ({
          ...prev,
          totalItems,
          totalPages
        }));
        const resultData = await response.json();
        if (Array.isArray(resultData)) {
          // **FIX:** Correctly append or replace items
          if (pagination.currentPage === 1) {
            setItems(resultData); // First page or reload: replace
          } else {
            setItems(prevItems => [...prevItems, ...resultData]); // Subsequent pages: append
          }
          // Cache the new data
          const dataToCache = {
            expires: Date.now() + CACHE_EXPIRATION_MS,
            data: {
              items: resultData,
              totalItems,
              totalPages
            }
          };
          sessionStorage.setItem(cacheKey, JSON.stringify(dataToCache));
        } else {
          if (pagination.currentPage === 1) {
            setItems([]);
          }
        }
      } catch (error) {
        if (error.name !== 'AbortError') {
          console.error('Error fetching data:', error);
          setItems([]);
        }
      } finally {
        if (!signal.aborted) {
          setIsLoading(false);
          setIsReloading(false);
          setIsFetchingMore(false);
          setLoadTime(performance.now() - startTime);
        }
      }
    };
    const debounceDelay = searchTerm !== '' && pagination.currentPage === 1 ? 300 : 0;
    const fetchDebounceTimer = setTimeout(fetchData, debounceDelay);
    return () => {
      clearTimeout(fetchDebounceTimer);
      abortController.abort();
    };
  }, [currentTab, pagination.currentPage, filters, sorting, searchTerm]);
  const activeTableColumns = (allColumnsConfig[currentTab] || []).filter(col => visibleColumns[col.key]);

  // --- RENDER ---
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsxs)("div", {
    className: "adpresso-react-app",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(_AppHeader__WEBPACK_IMPORTED_MODULE_3__["default"], {
      allColumns: allColumnsConfig[currentTab],
      visibleColumns: visibleColumns,
      setVisibleColumns: setVisibleColumns,
      logoUrl: logoUrl
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(_TabNavigation__WEBPACK_IMPORTED_MODULE_4__["default"], {
      currentTab: currentTab,
      setCurrentTab: handleTabChange,
      counts: counts
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)("div", {
      className: "adpresso-main-content",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsxs)("div", {
        className: `adpresso-data-table-container ${isReloading ? 'is-reloading' : ''}`,
        children: [isReloading && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)("div", {
          className: "adpresso-reloading-overlay",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_2__.Spinner, {})
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(_DataTable__WEBPACK_IMPORTED_MODULE_6__["default"], {
          items: items,
          isLoading: isLoading && items.length === 0 // Only show main loader on very first load
          ,
          isReloading: isReloading,
          columns: activeTableColumns,
          sorting: sorting,
          onSort: handleSort,
          filters: filters,
          onFilterChange: handleFilterChange,
          loadMoreRef: loadMoreRef,
          isFetchingMore: isFetchingMore,
          loadTime: loadTime
        })]
      })
    })]
  });
}
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (App);

/***/ }),

/***/ "./admin/assets/app/src/AppHeader.js":
/*!*******************************************!*\
  !*** ./admin/assets/app/src/AppHeader.js ***!
  \*******************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var _ScreenOptions__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./ScreenOptions */ "./admin/assets/app/src/ScreenOptions.js");
/* harmony import */ var _GlobalSearch__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./GlobalSearch */ "./admin/assets/app/src/GlobalSearch.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__);
/**
 * AdPresso - AppHeader Component
 * ==============================
 *
 * Renders the main header for the AdPresso admin application.
 * UPDATED: Now imports and renders the ScreenOptions component.
 */


 // Import the new component


const AppHeader = ({
  allColumns,
  visibleColumns,
  setVisibleColumns,
  logoUrl
}) => {
  // This component now receives props for the screen options.
  const dashboardUrl = '';
  const settingsUrl = '';
  const manualUrl = '';
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("header", {
    className: "adpresso-app-header",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
      className: "adpresso-header-left",
      children: logoUrl && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("img", {
        src: logoUrl,
        alt: "AdPresso Logo",
        className: "adpresso-logo"
      })
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
      className: "adpresso-header-center",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_GlobalSearch__WEBPACK_IMPORTED_MODULE_3__["default"], {})
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "adpresso-header-right",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "adpresso-quick-links adpresso-tooltip-wrapper",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__.Button, {
          isSecondary: true,
          href: dashboardUrl,
          icon: "admin-home",
          label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Dashboard', 'adpresso'),
          className: "adpresso-tooltip"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "adpresso-tooltip-text",
          children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Dashboard', 'adpresso')
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__.Button, {
          isSecondary: true,
          href: settingsUrl,
          icon: "admin-settings",
          label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Settings', 'adpresso'),
          className: "adpresso-tooltip"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "adpresso-tooltip-text",
          children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Settings', 'adpresso')
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__.Button, {
          isSecondary: true,
          href: manualUrl,
          icon: "welcome-learn-more",
          label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Manual', 'adpresso'),
          className: "adpresso-tooltip"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "adpresso-tooltip-text",
          children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Manual', 'adpresso')
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
        className: "adpresso-screen-options",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_ScreenOptions__WEBPACK_IMPORTED_MODULE_2__["default"], {
          allColumns: allColumns,
          visibleColumns: visibleColumns,
          setVisibleColumns: setVisibleColumns
        })
      })]
    })]
  });
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (AppHeader);

/***/ }),

/***/ "./admin/assets/app/src/DataTable.js":
/*!*******************************************!*\
  !*** ./admin/assets/app/src/DataTable.js ***!
  \*******************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/element */ "@wordpress/element");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_element__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__);
/* harmony import */ var _FilterPopover__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./FilterPopover */ "./admin/assets/app/src/FilterPopover.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__);
/**
 * AdPresso - DataTable Component
 * ==============================
 *
 * Renders the main table structure including a dynamic header and body.
 * It maps over the `items` array to render a `TableRow` for each item,
 * displaying only the columns specified in the `columns` prop.
 */





// NEU: Sub-Komponente für die "Conditions"-Zelle

const ConditionsCell = ({
  conditionsJson
}) => {
  if (!conditionsJson) {
    return '—';
  }
  try {
    var _raw$conditions;
    const raw = typeof conditionsJson === 'string' ? JSON.parse(conditionsJson) : conditionsJson;
    const root = (_raw$conditions = raw?.conditions) !== null && _raw$conditions !== void 0 ? _raw$conditions : raw;
    const entries = Array.isArray(root) ? root.flatMap(obj => {
      var _ref, _obj$conditions;
      return Object.entries((_ref = (_obj$conditions = obj?.conditions) !== null && _obj$conditions !== void 0 ? _obj$conditions : obj) !== null && _ref !== void 0 ? _ref : {});
    }) : Object.entries(root !== null && root !== void 0 ? root : {});

    // In [label, tooltip]-Paare transformieren
    const pairs = entries.filter(([k]) => k) // nur mit Key
    .map(([k, v]) => {
      const val = Array.isArray(v) ? v.join(', ') : String(v !== null && v !== void 0 ? v : '');
      // HTML im Tooltip entfernen (z. B. <br />)
      const tooltip = val.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
      return {
        label: k,
        tooltip
      };
    });
    if (pairs.length === 0) {
      return '—';
    }
    const display = pairs.slice(0, 3);
    const remainingCount = pairs.length - display.length;
    return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "adpresso-cell-conditions",
      children: [display.map(({
        label,
        tooltip
      }, index) => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
        className: "adpresso-table-badge adpresso-tooltip",
        children: [label, /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "adpresso-tooltip-text",
          children: tooltip || label
        })]
      }, index)), remainingCount > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
        className: "adpresso-table-badge is-more",
        children: ["+", remainingCount]
      })]
    });
  } catch (e) {
    console.error('Failed to parse conditions JSON:', conditionsJson, e);
    return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
      style: {
        color: 'red'
      },
      children: "Error"
    });
  }
};
const UsedInCell = ({
  usedInData
}) => {
  if (!usedInData || !usedInData.placements?.length && !usedInData.groups?.length) {
    return '—';
  }
  const {
    placements = [],
    groups = []
  } = usedInData;
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
    className: "adpresso-cell-used-in",
    children: [placements.length > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "used-in-section used-in-section-placements",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("strong", {
        className: "adpresso-table-badge",
        children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Placements', 'adpresso')
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("ul", {
        children: placements.map(placement => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("li", {
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("a", {
            href: placement.edit_link,
            children: [placement.title, " (#", placement.id, ")"]
          })
        }, `placement-${placement.id}`))
      })]
    }), groups.length > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "used-in-section used-in-section-groups",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("strong", {
        className: "adpresso-table-badge",
        children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Groups', 'adpresso')
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("ul", {
        children: groups.map(group => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("li", {
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("a", {
            href: group.edit_link,
            children: [group.title, " (#", group.id, ")"]
          })
        }, `group-${group.id}`))
      })]
    })]
  });
};

/**
 * Renders a single table row with dynamic cells based on the columns prop.
 * @param {object} props - Component props.
 * @param {object} props.item - The data item for the row (e.g., an ad, group).
 * @param {Array<object>} props.columns - The column configuration for visible columns.
 */
const TableRow = ({
  item,
  columns,
  activeColumns = []
}) => {
  const activeSet = new Set(activeColumns);

  /**
   * Renders the content for a single cell based on the column key.
   * This allows for custom rendering, e.g., making titles into links.
   * @param {object} col - The column configuration object.
   * @returns {React.ReactNode} The rendered cell content.
   */
  const renderCellContent = col => {
    const value = item[col.key]; // e.g., item['title'] or item['status']

    switch (col.key) {
      case 'type':
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.Fragment, {
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
            className: "adpresso-tooltip-wrapper",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("img", {
              src: item.image,
              alt: value,
              className: "adpresso-tooltip"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
              className: "adpresso-tooltip-text",
              children: value
            })]
          })
        });
      case 'title':
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("a", {
          href: item.edit_link,
          className: "row-title",
          children: value || (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('(No Title)', 'adpresso')
        });
      case 'status':
        // You can add more logic here to display status badges differently
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: `adpresso-status-badge status-${value}`,
          children: value
        });
      case 'preview':
        // Assumes 'value' is an image URL
        return value ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("img", {
          src: value,
          alt: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Ad preview', 'adpresso'),
          className: "ad-preview-thumbnail"
        }) : '—';
      case 'conditions':
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(ConditionsCell, {
          conditionsJson: item.conditions
        });
      case 'used_in':
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(UsedInCell, {
          usedInData: item.used_in
        });
      default:
        // Default rendering for simple text values
        return value || '—';
    }
  };
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("tr", {
    id: `post-${item.id}`,
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
      scope: "row",
      className: "check-column",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.CheckboxControl, {
        __nextHasNoMarginBottom: true
      })
    }), columns.map(col => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
      className: `column-${col.key} ${activeSet.has(col.key) ? 'is-filter-active' : ''}`,
      children: renderCellContent(col)
    }, col.key))]
  });
};

/**
 * Renders the table header dynamically based on the columns prop.
 * @param {object} props - Component props.
 * @param {Array<object>} props.columns - The column configuration for visible columns.
 */
const TableHeader = ({
  columns,
  sorting = {},
  onSort,
  filters,
  onFilterChange
}) => {
  // State to manage which filter popover is currently open
  const [activeFilterKey, setActiveFilterKey] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(null);
  // State to store the DOM element to which the popover should be anchored
  const [anchorEl, setAnchorEl] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(null);
  const [textDrafts, setTextDrafts] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)({});
  const DEBOUNCE_MS = 400;
  const MIN_CHARS = 3;
  const clearFilter = key => {
    onFilterChange(key, Array.isArray(filters[key]) ? [] : '');
    setTextDrafts?.(prev => ({
      ...prev,
      [key]: ''
    }));
  };
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    const next = {
      ...textDrafts
    };
    (columns || []).forEach(c => {
      if (c?.filter?.type === 'text' && next[c.key] === undefined) {
        next[c.key] = filters?.[c.key] || '';
      }
    });
    if (JSON.stringify(next) !== JSON.stringify(textDrafts)) {
      setTextDrafts(next);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [columns, filters]);

  // ADD: Debounce-Dispatch – erst ab 3 Zeichen suchen, bei <3 Zeichen ggf. Filter löschen
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    const timers = [];
    Object.entries(textDrafts).forEach(([key, val]) => {
      const trimmed = String(val || '').trim();
      timers.push(setTimeout(() => {
        if (trimmed.length === 0) {
          // Eingabe geleert → Filter löschen
          if (filters[key]) {
            onFilterChange(key, '');
          }
        } else if (trimmed.length >= MIN_CHARS) {
          // ab MIN_CHARS → Filter anwenden
          if (filters[key] !== trimmed) {
            onFilterChange(key, trimmed);
          }
        } else {
          // 1–2 Zeichen → bestehenden Filter entfernen, falls vorhanden
          if (filters[key]) {
            onFilterChange(key, '');
          }
        }
      }, DEBOUNCE_MS));
    });
    return () => timers.forEach(clearTimeout);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [textDrafts]);
  const openFilterPopover = (event, columnKey) => {
    event.preventDefault();
    setAnchorEl(event.currentTarget);
    setActiveFilterKey(columnKey);
  };
  const closeFilterPopover = () => {
    setActiveFilterKey(null);
    setAnchorEl(null);
  };
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("thead", {
    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("tr", {
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
        id: "cb",
        className: "manage-column column-cb check-column",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.CheckboxControl, {
          __nextHasNoMarginBottom: true
        })
      }), columns.map(col => {
        var _textDrafts$col$key;
        const isSortable = col.sortable;
        const filterType = col?.filter?.type || null;
        const isFilterable = !!col.filter;
        const isTextFilter = filterType === 'text';
        const isSorted = sorting.orderBy === col.key;
        const sortOrder = isSorted ? sorting.order : 'asc';
        const newOrder = isSorted && sortOrder === 'asc' ? 'desc' : 'asc';
        const isActiveFilter = !!filters[col.key] && (Array.isArray(filters[col.key]) ? filters[col.key].length > 0 : String(filters[col.key]).length > 0);
        const iconClass = filterType === 'date' ? 'dashicons-calendar-alt' : isTextFilter ? 'dashicons-search' : 'dashicons-filter';
        const textValue = isTextFilter ? filters[col.key] || '' : '';

        // console.log(`Column: ${col.key}, Sortable: ${isSortable}, Filterable: ${isFilterable}, Sorted: ${isSorted}, Active Filter: ${isActiveFilter}`);

        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("th", {
          scope: "col",
          id: col.key,
          className: `manage-column column-${col.key} adpresso-th ${isActiveFilter ? 'is-filter-active' : ''}`,
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
            className: "adpresso-th__inner",
            children: [isTextFilter && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("label", {
              className: `adpresso-th__search ${isActiveFilter ? 'is-active' : ''}`,
              htmlFor: `hdr-text-${col.key}`,
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: `adpresso-th__icon dashicons ${isActiveFilter ? 'dashicons-no' : iconClass}`,
                onClick: e => {
                  e.preventDefault();
                  if (isActiveFilter) {
                    clearFilter(col.key);
                  }
                },
                role: "button",
                "aria-label": isActiveFilter ? (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Clear filter', 'adpresso') : col.label,
                title: isActiveFilter ? (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Clear filter', 'adpresso') : ''
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.TextControl, {
                id: `hdr-text-${col.key}`,
                className: "adpresso-th__input",
                value: (_textDrafts$col$key = textDrafts[col.key]) !== null && _textDrafts$col$key !== void 0 ? _textDrafts$col$key : filters[col.key] || '',
                onChange: val => setTextDrafts(prev => ({
                  ...prev,
                  [col.key]: val
                })),
                placeholder: col.label,
                __nextHasNoMarginBottom: true
              })]
            }), !isTextFilter && col.filter && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Button, {
              className: `adpresso-th__chip ${filterType === 'date' ? 'is-date' : 'is-filter'} ${isActiveFilter ? 'is-active' : ''}`,
              onClick: e => openFilterPopover(e, col.key),
              "aria-haspopup": "dialog",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: `adpresso-th__icon dashicons ${isActiveFilter ? 'dashicons-no' : iconClass}`,
                onClick: e => {
                  e.stopPropagation();
                  if (isActiveFilter) {
                    clearFilter(col.key);
                  }
                },
                role: "button",
                "aria-label": isActiveFilter ? (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Clear filter', 'adpresso') : col.label,
                title: isActiveFilter ? (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Clear filter', 'adpresso') : ''
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: "adpresso-th__label",
                children: col.label
              })]
            }), !col.filter && !isTextFilter && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
              className: "adpresso-th__label",
              children: col.label
            }), isSortable && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("button", {
              type: "button",
              className: `adpresso-th__sort ${isSorted ? `is-sorted ${sortOrder}` : ''}`,
              "aria-label": isSorted ? sortOrder === 'asc' ? 'Sort ascending' : 'Sort descending' : 'Sort',
              onClick: e => {
                e.preventDefault();
                onSort(col.key, newOrder);
              },
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
                className: "adpresso-th__chevrons",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                  className: "chev up"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                  className: "chev down"
                })]
              })
            })]
          }), activeFilterKey === col.key && isFilterable && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_FilterPopover__WEBPACK_IMPORTED_MODULE_3__["default"], {
            anchorEl: anchorEl,
            onClose: closeFilterPopover,
            filterConfig: col.filter,
            filterKey: col.key,
            filterLabel: col.label,
            currentFilterValues: filters[col.key] || (Array.isArray(col.filter?.options) ? [] : ''),
            onApply: newValues => onFilterChange(col.key, newValues)
          })]
        }, col.key);
      })]
    })
  });
};

/**
 * Main DataTable Component
 * It now receives a 'columns' prop to determine which columns to render.
 */
const DataTable = ({
  items,
  isLoading,
  isReloading,
  columns,
  sorting,
  onSort,
  filters,
  onFilterChange,
  loadTime,
  loadMoreRef,
  isFetchingMore
}) => {
  // The `currentTab` prop is no longer needed here, as the parent
  // component (`App.js`) will pass the correct, pre-filtered `columns` array.

  if (isLoading && items.length === 0) {
    return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "adpresso-data-table-loading",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Spinner, {}), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("p", {
        children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Loading items...', 'adpresso')
      })]
    });
  }
  const colSpan = (columns?.length || 0) + 1;
  const activeFilterKeys = (columns || []).filter(c => !!filters[c.key] && (Array.isArray(filters[c.key]) ? filters[c.key].length > 0 : String(filters[c.key]).length > 0)).map(c => c.key);
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.Fragment, {
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("table", {
      className: "adpresso-data-table wp-list-table fixed",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(TableHeader, {
        columns: columns,
        sorting: sorting,
        onSort: onSort,
        filters: filters,
        onFilterChange: onFilterChange
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("tbody", {
        id: "the-list",
        children: [items.map(item => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(TableRow, {
          item: item,
          columns: columns,
          activeColumns: activeFilterKeys
        }, item.id)), !isLoading && !isReloading && items.length === 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("tr", {
          className: "adpresso-empty-row",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
            colSpan: colSpan,
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
              className: "adpresso-empty-message",
              children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('No items found for the current selection.', 'adpresso')
            })
          })
        })]
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "adpresso-table-footer",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
        ref: loadMoreRef,
        className: "adpresso-load-more-sentinel"
      }), isFetchingMore && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
        className: "adpresso-load-more-spinner",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Spinner, {})
      }), loadTime > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
        className: "adpresso-load-time",
        children: `${items.length} items loaded in ${loadTime.toFixed(0)} ms`
      })]
    })]
  });
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (DataTable);

/***/ }),

/***/ "./admin/assets/app/src/FilterBar.js":
/*!*******************************************!*\
  !*** ./admin/assets/app/src/FilterBar.js ***!
  \*******************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__);
/**
 * AdPresso - FilterBar Component
 * ==============================
 *
 * Renders the filter controls above the data table.
 * In the new design, this only includes dropdown filters.
 */



const FilterBar = ({
  currentTab,
  filters,
  setFilters,
  filterOptions // NEW: Pass filter options from App.js
}) => {
  // Get the filter definitions for the currently active tab
  const activeFilters = filterOptions[currentTab] || [];
  const handleFilterChange = (filterKey, value) => {
    setFilters(prevFilters => ({
      ...prevFilters,
      [filterKey]: value
    }));
  };

  // If there are no filters for the current tab, render nothing.
  if (activeFilters.length === 0) {
    return null;
  }
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
    className: "adpresso-filter-bar",
    children: activeFilters.map(filter => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__.SelectControl, {
      label: filter.label,
      value: filters[filter.key] || '',
      options: filter.options,
      onChange: value => handleFilterChange(filter.key, value),
      __nextHasNoMarginBottom: true
    }, filter.key))
  });
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (FilterBar);

/***/ }),

/***/ "./admin/assets/app/src/FilterPopover.js":
/*!***********************************************!*\
  !*** ./admin/assets/app/src/FilterPopover.js ***!
  \***********************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/element */ "@wordpress/element");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_element__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__);
/* harmony import */ var _wordpress_url__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! @wordpress/url */ "@wordpress/url");
/* harmony import */ var _wordpress_url__WEBPACK_IMPORTED_MODULE_3___default = /*#__PURE__*/__webpack_require__.n(_wordpress_url__WEBPACK_IMPORTED_MODULE_3__);
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__);
/**
 * AdPresso - FilterPopover Component
 * ==================================
 *
 * Renders the popover/overlay for filtering a specific column.
 * UPDATED: Now supports a 'searchable_list' type, which fetches options
 * dynamically from a REST API endpoint as the user types.
 */





// Get AJAX data localized from PHP

const localizedData = window.adpressoAdminData || {};
const {
  restApiBaseUrl,
  apiNonce
} = {
  restApiBaseUrl: '/wp-json/',
  ...localizedData
};
const normalize = (s = '') => String(s).normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

/**
 * A custom hook for debouncing a value.
 * @param {*} value The value to debounce.
 * @param {number} delay The debounce delay in milliseconds.
 * @returns {*} The debounced value.
 */
const useDebounce = (value, delay) => {
  const [debouncedValue, setDebouncedValue] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(value);
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    const handler = setTimeout(() => {
      setDebouncedValue(value);
    }, delay);
    return () => {
      clearTimeout(handler);
    };
  }, [value, delay]);
  return debouncedValue;
};
const FilterPopover = ({
  anchorEl,
  onClose,
  filterConfig,
  filterKey,
  filterLabel,
  currentFilterValues,
  // This is an array of selected IDs, e.g., ['1', '5']
  onApply
}) => {
  // Temporary state to hold selections within the popover before applying.
  const [tempSelection, setTempSelection] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(currentFilterValues || []);
  const [searchQuery, setSearchQuery] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)('');
  const [fetchedOptions, setFetchedOptions] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)([]);
  const [isLoading, setIsLoading] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(false);
  const debouncedSearchQuery = useDebounce(searchQuery, 300);
  const isSingle = filterConfig?.selection === 'single';
  const isSearchableList = filterConfig.type === 'searchable_list';
  const isCheckboxList = filterConfig.type === 'checkbox_list';
  const shouldShowSearch = isSearchableList || isCheckboxList && (filterConfig.searchable || (filterConfig.options?.length || 0) > 10);
  const optionsForCounts = isSearchableList ? fetchedOptions : filterConfig.options || [];
  const hasCounts = filterConfig.showCounts !== false && optionsForCounts.some(opt => typeof opt?.count === 'number');
  // ADD: aktuell verfügbare Optionen (searchable_list: vom Server gefiltert)
  const allOptions = isSearchableList ? fetchedOptions || [] : filterConfig.options || [];

  // ADD: sichtbare Optionen gemäß lokalem Suchstring (Variante A: nur Treffer)
  const q = normalize(searchQuery);
  const visibleOptions = isCheckboxList && q ? allOptions.filter(opt => normalize(opt.label).includes(q)) : allOptions;

  // ADD: Werte der sichtbaren Optionen + SelectAll-Status
  const visibleValues = visibleOptions.map(o => o.value);
  const allVisibleSelected = visibleValues.length > 0 && visibleValues.every(v => tempSelection.includes(v));
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    setSearchQuery('');
  }, [filterKey, anchorEl]);

  // Effect to fetch options when the popover opens or the search term changes.
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    // Only applies to searchable lists
    if (filterConfig.type !== 'searchable_list') {
      return;
    }
    const abortController = new AbortController();
    const {
      signal
    } = abortController;
    const fetchOptions = async () => {
      setIsLoading(true);

      // Get the specific endpoint path from the config.
      const endpointPath = filterConfig.rest_endpoint; // e.g., 'adpresso/v1/filter-options/users'
      if (!endpointPath) {
        console.error(`FilterPopover: rest_endpoint is not defined in filter config for filter '${filterKey}'.`);
        setIsLoading(false);
        return;
      }

      // Build the query arguments
      const queryArgs = {};
      if (debouncedSearchQuery) {
        queryArgs.search = debouncedSearchQuery;
      }
      if (tempSelection.length > 0) {
        queryArgs.include = tempSelection;
      }

      // Construct the final URL using the base REST URL and the specific endpoint path
      const finalUrl = (0,_wordpress_url__WEBPACK_IMPORTED_MODULE_3__.addQueryArgs)(`${restApiBaseUrl}${endpointPath}`, queryArgs);
      try {
        const response = await fetch(finalUrl, {
          signal,
          headers: {
            'X-WP-Nonce': apiNonce
          }
        });
        if (!response.ok) {
          throw new Error('Network response was not ok');
        }
        const options = await response.json();

        // Merge fetched options with currently selected ones to ensure labels are always present
        const combinedOptions = [...options];
        const fetchedValues = options.map(opt => opt.value);

        // If a selected item is not in the fetched list, we might need to fetch its label separately.
        // For now, this logic ensures search results are displayed correctly.
        // TODO: Add logic to fetch labels for `include` IDs that are not in the search result.

        setFetchedOptions(combinedOptions);
      } catch (error) {
        if (error.name !== 'AbortError') {
          console.error(`FilterPopover: Failed to fetch options from '${endpointPath}'.`, error);
        }
      } finally {
        if (!signal.aborted) {
          setIsLoading(false);
        }
      }
    };
    fetchOptions();
    return () => abortController.abort();
  }, [debouncedSearchQuery, filterConfig.type, filterConfig.rest_endpoint]); // Re-fetch when search term changes

  const handleCheckboxChange = (isChecked, value) => {
    if (isSingle) {
      setTempSelection(isChecked ? [value] : []);
    } else {
      setTempSelection(prev => isChecked ? Array.from(new Set([...prev, value])) // duplicates vermeiden
      : prev.filter(v => v !== value));
    }
  };
  const handleApply = () => {
    onApply(tempSelection);
    onClose();
  };
  const handleReset = () => {
    onApply([]);
    onClose();
  };
  const OptionRow = ({
    option,
    checked,
    onToggle,
    isSingle
  }) => {
    console.log(option);
    const onRowClick = e => {
      // Klicks auf das Input nicht doppelt verarbeiten
      if (e.target.tagName === 'INPUT' || e.target.closest('input')) {
        return;
      }
      onToggle(!checked, option.value);
    };
    const onKey = e => {
      if (e.key === ' ' || e.key === 'Enter') {
        e.preventDefault();
        onToggle(!checked, option.value);
      }
    };
    return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: `adpresso-filter-option ${checked ? 'is-selected' : ''}`,
      role: isSingle ? 'radio' : 'checkbox',
      "aria-checked": checked,
      tabIndex: 0,
      onClick: onRowClick,
      onKeyDown: onKey,
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.CheckboxControl, {
        __nextHasNoMarginBottom: true,
        checked: checked,
        onChange: isChecked => onToggle(isChecked, option.value),
        label: option.label
      }), typeof option.count === 'number' && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
        className: "adpresso-filter-option__count",
        children: option.count
      })]
    });
  };
  const renderFilterContent = () => {
    const filterType = filterConfig.type || 'checkbox_list';
    let optionsToShow = [];
    if (filterType === 'searchable_list') {
      optionsToShow = fetchedOptions;
    } else {
      optionsToShow = filterConfig.options || [];
    }
    switch (filterType) {
      case 'searchable_list':
      case 'checkbox_list':
        const q = normalize(searchQuery);
        const filteredOptions = optionsToShow.filter(option => {
          if (filterType === 'checkbox_list') {
            if (!q) {
              return true;
            }
            return normalize(option.label).includes(q);
          }
          // searchable_list: remote fetch already filtered; show all returned
          return true;
        });
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
          className: "adpresso-filter-popover-options",
          role: isSingle ? 'radiogroup' : undefined,
          children: [isLoading && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Spinner, {}), !isLoading && visibleOptions.map(option => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(OptionRow, {
            option: option,
            checked: tempSelection.includes(option.value),
            onToggle: handleCheckboxChange,
            isSingle: isSingle
          }, option.value)), !isLoading && visibleOptions.length === 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("p", {
            className: "no-results",
            children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('No options found.', 'adpresso')
          })]
        });
      default:
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("p", {
          children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('This filter type is not yet supported.', 'adpresso')
        });
    }
  };
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Popover, {
    anchor: anchorEl,
    onClose: onClose,
    className: "adpresso-filter-popover",
    focusOnMount: "firstElement",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "adpresso-filter-popover-header",
      children: [shouldShowSearch && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.TextControl, {
        className: "adpresso-filter-popover-search",
        value: searchQuery,
        onChange: setSearchQuery,
        placeholder: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Search options...', 'adpresso'),
        __nextHasNoMarginBottom: true
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "adpresso-filter-popover-actions",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Button, {
          isPrimary: true,
          onClick: handleApply,
          children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('OK', 'adpresso')
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Button, {
          isSecondary: true,
          onClick: handleReset,
          children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Reset', 'adpresso')
        })]
      })]
    }), hasCounts && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "adpresso-filter-popover-subheader",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "left",
        children: [isCheckboxList && !isSingle && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.CheckboxControl, {
          __nextHasNoMarginBottom: true,
          checked: allVisibleSelected,
          onChange: checked => {
            setTempSelection(prev => {
              if (checked) {
                return Array.from(new Set([...prev, ...visibleValues]));
              }
              return prev.filter(v => !visibleValues.includes(v));
            });
          }
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "label",
          children: filterLabel || filterKey
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
        className: "right",
        children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Count', 'adpresso')
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
      className: "adpresso-filter-popover-content",
      children: renderFilterContent()
    })]
  });
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (FilterPopover);

/***/ }),

/***/ "./admin/assets/app/src/GlobalSearch.js":
/*!**********************************************!*\
  !*** ./admin/assets/app/src/GlobalSearch.js ***!
  \**********************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/element */ "@wordpress/element");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_element__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__);
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__);
/**
 * AdPresso - GlobalSearch Component
 * =================================
 *
 * A self-contained React component for the global "Command Palette" search.
 * It handles its own state, data fetching with debouncing, and renders the results.
 */




// Get AJAX data localized from PHP

const localizedData = window.adpressoAdminData || {};
const {
  globalSearchAjaxUrl,
  globalSearchNonce
} = {
  globalSearchAjaxUrl: window.ajaxurl || '',
  globalSearchNonce: '',
  ...localizedData
};
const GlobalSearch = () => {
  const [searchTerm, setSearchTerm] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)('');
  const [results, setResults] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)([]);
  const [isLoading, setIsLoading] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(false);
  const [isPanelOpen, setIsPanelOpen] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(false);
  const [activeIndex, setActiveIndex] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(-1);
  const searchContainerRef = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useRef)(null);

  // Custom hook for debouncing
  const useDebounce = (value, delay) => {
    const [debouncedValue, setDebouncedValue] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)(value);
    (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
      const handler = setTimeout(() => {
        setDebouncedValue(value);
      }, delay);
      return () => {
        clearTimeout(handler);
      };
    }, [value, delay]);
    return debouncedValue;
  };
  const debouncedSearchTerm = useDebounce(searchTerm, 300);

  // Effect to fetch data when the debounced search term changes
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    if (debouncedSearchTerm.length < 2) {
      setResults([]);
      if (isPanelOpen) setIsPanelOpen(false);
      return;
    }
    const abortController = new AbortController();
    const {
      signal
    } = abortController;
    const fetchResults = async () => {
      setIsLoading(true);
      setIsPanelOpen(true);
      const formData = new URLSearchParams();
      formData.append('action', 'adpresso_global_search');
      formData.append('_ajax_nonce', globalSearchNonce);
      formData.append('s', debouncedSearchTerm);
      try {
        const response = await fetch(globalSearchAjaxUrl, {
          method: 'POST',
          body: formData,
          signal
        });
        if (!response.ok) throw new Error('Network response was not ok.');
        const data = await response.json();
        if (data.success) {
          setResults(data.data);
          setActiveIndex(-1); // Reset active index on new results
        } else {
          throw new Error(data.data?.message || 'Failed to fetch results.');
        }
      } catch (error) {
        if (error.name !== 'AbortError') {
          console.error("Global Search Error:", error);
          setResults([{
            isError: true,
            title: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Search request failed.', 'adpresso')
          }]);
        }
      } finally {
        if (!signal.aborted) {
          setIsLoading(false);
        }
      }
    };
    fetchResults();
    return () => abortController.abort();
  }, [debouncedSearchTerm]);

  // Effect to handle clicks outside the component to close the results panel
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    const handleClickOutside = event => {
      if (searchContainerRef.current && !searchContainerRef.current.contains(event.target)) {
        setIsPanelOpen(false);
      }
    };
    document.addEventListener('mousedown', handleClickOutside);
    return () => document.removeEventListener('mousedown', handleClickOutside);
  }, []);

  // Handle keyboard navigation
  const handleKeyDown = e => {
    if (results.length === 0) return;
    switch (e.key) {
      case 'ArrowDown':
        e.preventDefault();
        setActiveIndex(prev => prev < results.length - 1 ? prev + 1 : 0);
        break;
      case 'ArrowUp':
        e.preventDefault();
        setActiveIndex(prev => prev > 0 ? prev - 1 : results.length - 1);
        break;
      case 'Enter':
        e.preventDefault();
        if (activeIndex >= 0 && results[activeIndex] && results[activeIndex].url) {
          window.location.href = results[activeIndex].url;
        }
        break;
      case 'Escape':
        setIsPanelOpen(false);
        break;
    }
  };
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
    className: "adpresso-global-search-container",
    ref: searchContainerRef,
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
      className: "dashicons dashicons-search"
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("input", {
      type: "search",
      id: "adpresso-global-search-input",
      placeholder: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Search entities and settings...', 'adpresso'),
      value: searchTerm,
      onChange: e => setSearchTerm(e.target.value),
      onFocus: () => {
        if (searchTerm.length > 1) setIsPanelOpen(true);
      },
      onKeyDown: handleKeyDown,
      autoComplete: "off"
    }), isPanelOpen && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("ul", {
      className: "adpresso-search-results",
      children: [isLoading ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("li", {
        className: "adpresso-search-result-item is-loading",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Spinner, {})
      }) : results.map((item, index) => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("li", {
        className: `adpresso-search-result-item result-type--${item.type_slug} ${index === activeIndex ? 'is-active' : ''}`,
        children: item.isError ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
          className: "error-message",
          children: item.title
        }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("a", {
          href: item.url,
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
            className: "result-title",
            children: item.title
          }), item.description && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
            className: "result-description",
            children: item.description
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
            className: "result-context",
            children: `${item.type}${item.context ? ' - ' + item.context : ''}`
          })]
        })
      }, item.url || index)), results.length === 0 && !isLoading && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("li", {
        className: "adpresso-search-result-item no-results",
        children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('No results found.', 'adpresso')
      })]
    })]
  });
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (GlobalSearch);

/***/ }),

/***/ "./admin/assets/app/src/ScreenOptions.js":
/*!***********************************************!*\
  !*** ./admin/assets/app/src/ScreenOptions.js ***!
  \***********************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__);
/**
 * AdPresso - ScreenOptions Component
 * =================================
 *
 * Renders a dropdown panel similar to WordPress's "Screen Options",
 * allowing users to toggle the visibility of columns in the data table.
 */



const ScreenOptions = ({
  allColumns,
  visibleColumns,
  setVisibleColumns
}) => {
  const toggleColumn = columnKey => {
    const newVisibleColumns = {
      ...visibleColumns
    };
    newVisibleColumns[columnKey] = !newVisibleColumns[columnKey];
    setVisibleColumns(newVisibleColumns);
  };
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__.Dropdown, {
    className: "adpresso-screen-options-dropdown",
    contentClassName: "adpresso-screen-options-content",
    popoverProps: {
      placement: 'bottom-end'
    },
    renderToggle: ({
      isOpen,
      onToggle
    }) => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__.Button, {
      onClick: onToggle,
      "aria-expanded": isOpen,
      isSecondary: true,
      children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Screen Options', 'adpresso')
    }),
    renderContent: () => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
      className: "adpresso-screen-options-panel",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("fieldset", {
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("legend", {
          className: "",
          children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Columns', 'adpresso')
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
          className: "adpresso-screen-options-columns",
          children: allColumns.map(column => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__.CheckboxControl, {
            label: column.label,
            checked: visibleColumns[column.key],
            onChange: () => toggleColumn(column.key),
            __nextHasNoMarginBottom: true
          }, column.key))
        })]
      })
    })
  });
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (ScreenOptions);

/***/ }),

/***/ "./admin/assets/app/src/TabNavigation.js":
/*!***********************************************!*\
  !*** ./admin/assets/app/src/TabNavigation.js ***!
  \***********************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__);
/**
 * AdPresso - TabNavigation Component
 * ==================================
 *
 * Renders the main tab navigation for switching between Ads, Groups, and Placements.
 * It receives the current tab and the function to set the new tab as props.
 */



const TabNavigation = ({
  currentTab,
  setCurrentTab,
  counts
}) => {
  // The tabs configuration. This could be passed as a prop in the future.
  const tabs = [{
    id: 'ads',
    label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Ads', 'adpresso')
  }, {
    id: 'groups',
    label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Groups', 'adpresso')
  }, {
    id: 'placements',
    label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)('Placements', 'adpresso')
  }];
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("nav", {
    className: "adpresso-tab-navigation",
    children: tabs.map(tab => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
      className: `adpresso-tab-item ${currentTab === tab.id ? 'is-active' : ''}`,
      onClick: () => setCurrentTab(tab.id),
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("span", {
        className: "adpresso-tab-count",
        children: counts[tab.id] || 0
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("span", {
        className: "adpresso-tab-label",
        children: tab.label
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_0__.Button, {
        className: "adpresso-add-new-button",
        isPrimary: true,
        icon: "plus"
        // href={addNewLinks[tab.id]} // Annahme: addNewLinks wird übergeben
        ,
        title: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_1__.__)(`Add New ${tab.label}`, 'adpresso')
      })]
    }, tab.id))
  });
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (TabNavigation);

/***/ }),

/***/ "./admin/assets/app/src/scss/main.scss":
/*!*********************************************!*\
  !*** ./admin/assets/app/src/scss/main.scss ***!
  \*********************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
// extracted by mini-css-extract-plugin


/***/ }),

/***/ "@wordpress/components":
/*!************************************!*\
  !*** external ["wp","components"] ***!
  \************************************/
/***/ ((module) => {

module.exports = window["wp"]["components"];

/***/ }),

/***/ "@wordpress/element":
/*!*********************************!*\
  !*** external ["wp","element"] ***!
  \*********************************/
/***/ ((module) => {

module.exports = window["wp"]["element"];

/***/ }),

/***/ "@wordpress/i18n":
/*!******************************!*\
  !*** external ["wp","i18n"] ***!
  \******************************/
/***/ ((module) => {

module.exports = window["wp"]["i18n"];

/***/ }),

/***/ "@wordpress/url":
/*!*****************************!*\
  !*** external ["wp","url"] ***!
  \*****************************/
/***/ ((module) => {

module.exports = window["wp"]["url"];

/***/ }),

/***/ "react/jsx-runtime":
/*!**********************************!*\
  !*** external "ReactJSXRuntime" ***!
  \**********************************/
/***/ ((module) => {

module.exports = window["ReactJSXRuntime"];

/***/ })

/******/ 	});
/************************************************************************/
/******/ 	// The module cache
/******/ 	var __webpack_module_cache__ = {};
/******/ 	
/******/ 	// The require function
/******/ 	function __webpack_require__(moduleId) {
/******/ 		// Check if module is in cache
/******/ 		var cachedModule = __webpack_module_cache__[moduleId];
/******/ 		if (cachedModule !== undefined) {
/******/ 			return cachedModule.exports;
/******/ 		}
/******/ 		// Create a new module (and put it into the cache)
/******/ 		var module = __webpack_module_cache__[moduleId] = {
/******/ 			// no module.id needed
/******/ 			// no module.loaded needed
/******/ 			exports: {}
/******/ 		};
/******/ 	
/******/ 		// Execute the module function
/******/ 		__webpack_modules__[moduleId](module, module.exports, __webpack_require__);
/******/ 	
/******/ 		// Return the exports of the module
/******/ 		return module.exports;
/******/ 	}
/******/ 	
/************************************************************************/
/******/ 	/* webpack/runtime/compat get default export */
/******/ 	(() => {
/******/ 		// getDefaultExport function for compatibility with non-harmony modules
/******/ 		__webpack_require__.n = (module) => {
/******/ 			var getter = module && module.__esModule ?
/******/ 				() => (module['default']) :
/******/ 				() => (module);
/******/ 			__webpack_require__.d(getter, { a: getter });
/******/ 			return getter;
/******/ 		};
/******/ 	})();
/******/ 	
/******/ 	/* webpack/runtime/define property getters */
/******/ 	(() => {
/******/ 		// define getter functions for harmony exports
/******/ 		__webpack_require__.d = (exports, definition) => {
/******/ 			for(var key in definition) {
/******/ 				if(__webpack_require__.o(definition, key) && !__webpack_require__.o(exports, key)) {
/******/ 					Object.defineProperty(exports, key, { enumerable: true, get: definition[key] });
/******/ 				}
/******/ 			}
/******/ 		};
/******/ 	})();
/******/ 	
/******/ 	/* webpack/runtime/hasOwnProperty shorthand */
/******/ 	(() => {
/******/ 		__webpack_require__.o = (obj, prop) => (Object.prototype.hasOwnProperty.call(obj, prop))
/******/ 	})();
/******/ 	
/******/ 	/* webpack/runtime/make namespace object */
/******/ 	(() => {
/******/ 		// define __esModule on exports
/******/ 		__webpack_require__.r = (exports) => {
/******/ 			if(typeof Symbol !== 'undefined' && Symbol.toStringTag) {
/******/ 				Object.defineProperty(exports, Symbol.toStringTag, { value: 'Module' });
/******/ 			}
/******/ 			Object.defineProperty(exports, '__esModule', { value: true });
/******/ 		};
/******/ 	})();
/******/ 	
/************************************************************************/
var __webpack_exports__ = {};
// This entry needs to be wrapped in an IIFE because it needs to be isolated against other modules in the chunk.
(() => {
/*!***************************************!*\
  !*** ./admin/assets/app/src/index.js ***!
  \***************************************/
__webpack_require__.r(__webpack_exports__);
/* harmony import */ var _scss_main_scss__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ./scss/main.scss */ "./admin/assets/app/src/scss/main.scss");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/element */ "@wordpress/element");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_element__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var _App__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./App */ "./admin/assets/app/src/App.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__);
/**
 * AdPresso - Main React Application Entry Point
 * ============================================
 *
 * This file is the root of the React application. It finds the host element
 * in the DOM (rendered by PHP) and mounts the main <App /> component into it.
 */

// Import React and ReactDOM, which are provided by WordPress as dependencies.


// Import React and ReactDOM, which are provided by WordPress as dependencies.



// Find the root DOM element that our PHP screen class renders.

const rootElement = document.getElementById('adpresso-react-app-root');

// Ensure the root element exists before trying to render the app.
if (rootElement) {
  // Use the `render` function from @wordpress/element.
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_1__.render)(/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_App__WEBPACK_IMPORTED_MODULE_2__["default"], {}), rootElement);
} else {
  console.error('AdPresso React App: Could not find the root element #adpresso-react-app-root. App cannot be mounted.');
}
})();

/******/ })()
;
//# sourceMappingURL=index.js.map