/******/ (() => { // webpackBootstrap
/******/ 	"use strict";
/******/ 	var __webpack_modules__ = ({

/***/ "./admin/assets/block/src/block.json":
/*!*******************************************!*\
  !*** ./admin/assets/block/src/block.json ***!
  \*******************************************/
/***/ ((module) => {

module.exports = /*#__PURE__*/JSON.parse('{"$schema":"https://schemas.wp.org/trunk/block.json","apiVersion":2,"name":"adpresso/ad-inserter","title":"AdPresso Inserter","category":"widgets","icon":"megaphone","description":"Inserts an Ad, Group, or Manual Placement into your content.","keywords":["ad","adpresso","banner","advertisement"],"textdomain":"adpresso","attributes":{"selectedItem":{"type":"string","default":""}},"editorScript":"file:./build/index.js","editorStyle":"file:./build/index.css","style":"file:./build/style-index.css"}');

/***/ }),

/***/ "@wordpress/block-editor":
/*!*************************************!*\
  !*** external ["wp","blockEditor"] ***!
  \*************************************/
/***/ ((module) => {

module.exports = window["wp"]["blockEditor"];

/***/ }),

/***/ "@wordpress/blocks":
/*!********************************!*\
  !*** external ["wp","blocks"] ***!
  \********************************/
/***/ ((module) => {

module.exports = window["wp"]["blocks"];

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
/*!*****************************************!*\
  !*** ./admin/assets/block/src/index.js ***!
  \*****************************************/
__webpack_require__.r(__webpack_exports__);
/* harmony import */ var _wordpress_blocks__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @wordpress/blocks */ "@wordpress/blocks");
/* harmony import */ var _wordpress_blocks__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_wordpress_blocks__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _wordpress_block_editor__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/block-editor */ "@wordpress/block-editor");
/* harmony import */ var _wordpress_block_editor__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_block_editor__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! @wordpress/components */ "@wordpress/components");
/* harmony import */ var _wordpress_components__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(_wordpress_components__WEBPACK_IMPORTED_MODULE_2__);
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! @wordpress/i18n */ "@wordpress/i18n");
/* harmony import */ var _wordpress_i18n__WEBPACK_IMPORTED_MODULE_3___default = /*#__PURE__*/__webpack_require__.n(_wordpress_i18n__WEBPACK_IMPORTED_MODULE_3__);
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! @wordpress/element */ "@wordpress/element");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_4___default = /*#__PURE__*/__webpack_require__.n(_wordpress_element__WEBPACK_IMPORTED_MODULE_4__);
/* harmony import */ var _block_json__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./block.json */ "./admin/assets/block/src/block.json");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__);
/**
 * AdPresso Block
 * ==========================
 *
 * This file registers the AdPresso block and defines its behavior
 * within the Gutenberg editor. It uses data localized from the server
 * to populate a dropdown menu for selecting Ads, Groups, or Manual Placements.
 */







// Import the block's metadata from block.json.


const blockData = window.adpressoBlockAdInserterData || {};
const {
  ads,
  groups,
  manualPlacements,
  i18n,
  editLinks
} = {
  ads: [],
  groups: [],
  manualPlacements: [],
  i18n: {},
  editLinks: {},
  ...blockData
};

/**
 * The edit function describes the structure of the block in the editor.
 *
 * @param {object} props The block's properties.
 * @return {WPElement} Element to render.
 */
function Edit(props) {
  const {
    attributes,
    setAttributes
  } = props;
  const {
    selectedItem
  } = attributes;
  const blockProps = (0,_wordpress_block_editor__WEBPACK_IMPORTED_MODULE_1__.useBlockProps)();
  console.log('AdPresso Block: Received data from PHP:', {
    ads,
    groups,
    manualPlacements
  });

  // Prepare the options for the SelectControl component.
  const selectOptions = [{
    value: '',
    label: i18n.selectItem || 'Select an item...'
  },
  // --- Ads Optgroup ---
  ...(ads.length > 0 ? [{
    label: i18n.adsOptgroup || 'Ads',
    options: ads.map(ad => ({
      value: ad.value,
      label: ad.label
    }))
  }] : []),
  // --- Groups Optgroup ---
  ...(groups.length > 0 ? [{
    label: i18n.groupsOptgroup || 'Groups',
    options: groups.map(group => ({
      value: group.value,
      label: group.label
    }))
  }] : []),
  // --- Manual Placements Optgroup ---
  ...(manualPlacements.length > 0 ? [{
    label: i18n.placementsOptgroup || 'Manual Placements',
    options: manualPlacements.map(placement => ({
      value: placement.value,
      label: placement.label
    }))
  }] : [])];
  const flatOptions = [{
    value: '',
    label: i18n.selectItem || 'Select an item...'
  },
  // Optional: Visual separator for Ads
  ...(ads.length > 0 ? [{
    value: '',
    label: '----- ' + (i18n.adsOptgroup || 'Ads') + ' -----',
    disabled: true
  }] : []), ...ads.map(ad => ({
    value: ad.value,
    label: `[Ad] ${ad.label}`
  })),
  // Optional: Visual separator for Groups
  ...(groups.length > 0 ? [{
    value: '',
    label: '----- ' + (i18n.groupsOptgroup || 'Groups') + ' -----',
    disabled: true
  }] : []), ...groups.map(group => ({
    value: group.value,
    label: `[Group] ${group.label}`
  })),
  // Optional: Visual separator for Manual Placements
  ...(manualPlacements.length > 0 ? [{
    value: '',
    label: '----- ' + (i18n.placementsOptgroup || 'Manual Placements') + ' -----',
    disabled: true
  }] : []), ...manualPlacements.map(placement => ({
    value: placement.value,
    label: `[Placement] ${placement.label}`
  }))];
  console.log('AdPresso Block: Constructed options for SelectControl:', JSON.stringify(selectOptions, null, 2));
  console.log('AdPresso Block: Flat options for SelectControl:', JSON.stringify(flatOptions, null, 2));

  /**
   * Handles changes to the select control.
   * @param {string} newItemValue The new value from the select control.
   */
  const onSelectItem = newItemValue => {
    setAttributes({
      selectedItem: newItemValue
    });
  };

  /**
   * Gets the label of the currently selected item for display.
   * @return {string} The label of the selected item.
   */
  const getSelectedItemLabel = () => {
    for (const group of selectOptions) {
      if (group.options) {
        const found = group.options.find(opt => opt.value === selectedItem);
        if (found) return found.label;
      }
    }
    return '...';
  };

  /**
   * Gets the edit link for the currently selected item.
   * @return {string|null} The edit URL or null.
   */
  const getEditLink = () => {
    if (!selectedItem) return null;
    const [type, id] = selectedItem.split('_');
    if (!id || !editLinks[type]) return null;
    return editLinks[type].replace('%ID%', id);
  };
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsxs)(_wordpress_element__WEBPACK_IMPORTED_MODULE_4__.Fragment, {
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)("div", {
      ...blockProps,
      children: !selectedItem ?
      /*#__PURE__*/
      // Display a placeholder component if no item is selected
      (0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_2__.Placeholder, {
        icon: "megaphone",
        label: i18n.blockTitle || 'AdPresso Inserter',
        instructions: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_3__.__)('Select an Ad, Group, or Manual Placement from the dropdown below.', 'adpresso'),
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_2__.SelectControl, {
          label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_3__.__)('Select Item', 'adpresso'),
          hideLabelFromVision: true,
          value: selectedItem,
          options: selectOptions,
          onChange: onSelectItem
        })
      }) :
      /*#__PURE__*/
      // Display a summary of the selected item
      (0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsxs)("div", {
        className: "adpresso-block-placeholder-preview",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)("div", {
          className: "adpresso-block-placeholder-label",
          children: i18n.blockTitle || 'AdPresso Inserter'
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsxs)("div", {
          className: "adpresso-block-placeholder-selection",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)("span", {
            children: getSelectedItemLabel()
          }), getEditLink() && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_2__.ExternalLink, {
            className: "adpresso-block-edit-link",
            href: getEditLink(),
            title: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_3__.__)('Edit selected item', 'adpresso'),
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)("span", {
              className: "dashicons dashicons-edit"
            })
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_2__.SelectControl, {
          label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_3__.__)('Change Item', 'adpresso'),
          hideLabelFromVision: true,
          value: selectedItem,
          options: flatOptions,
          onChange: onSelectItem,
          className: "adpresso-block-reselect"
        })]
      })
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)(_wordpress_block_editor__WEBPACK_IMPORTED_MODULE_1__.InspectorControls, {
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_2__.PanelBody, {
        title: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_3__.__)('Block Settings', 'adpresso'),
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_6__.jsx)("p", {
          children: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_3__.__)('Alignment and size settings are managed within the Placement itself for consistency. For advanced layout options, please use a "Manual Placement".', 'adpresso')
        })
      })
    })]
  });
}

/**
 * Register the block.
 */
(0,_wordpress_blocks__WEBPACK_IMPORTED_MODULE_0__.registerBlockType)(_block_json__WEBPACK_IMPORTED_MODULE_5__.name, {
  /**
   * The edit function is what the user sees in the editor.
   */
  edit: Edit,
  /**
   * The save function defines how the block is rendered on the frontend.
   * Returning null because we are using server-side rendering via `render_callback`.
   */
  save: () => {
    return null;
  }
});
})();

/******/ })()
;
//# sourceMappingURL=index.js.map