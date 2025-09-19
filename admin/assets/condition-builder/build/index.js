/******/ (() => { // webpackBootstrap
/******/ 	"use strict";
/******/ 	var __webpack_modules__ = ({

/***/ "./admin/assets/condition-builder/src/ConditionBuilder.js":
/*!****************************************************************!*\
  !*** ./admin/assets/condition-builder/src/ConditionBuilder.js ***!
  \****************************************************************/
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
 * AdPresso - Condition Builder Component (Mailchimp-Style)
 * =========================================================
 *
 */





const generateUniqueId = () => `item_${Math.random().toString(36).substring(2, 9)}`;
const ConditionRow = ({
  condition,
  availableConditions,
  onUpdate,
  onRemove
}) => {
  const {
    type,
    operator,
    value
  } = condition;
  const currentConditionConfig = availableConditions[type] || {
    operators: {},
    valueField: {
      type: 'text'
    }
  };
  const operatorOptions = Object.entries(currentConditionConfig.operators || {}).map(([opValue, opLabel]) => ({
    label: opLabel,
    value: opValue
  }));
  const handleUpdate = (key, newValue) => {
    onUpdate({
      ...condition,
      [key]: newValue
    });
  };

  /**
   * Dynamically renders the correct value input field based on the condition's config.
   * A unique `key` is added to force React to re-mount the component when the type changes.
   */
  const renderValueField = () => {
    const {
      valueField
    } = currentConditionConfig;
    const fieldType = valueField.type || 'text';
    const fieldKey = `${condition.id}-value-field-${type}`;
    switch (fieldType) {
      case 'select':
        const selectOptions = Object.entries(valueField.options || {}).map(([optValue, optLabel]) => ({
          label: optLabel,
          value: optValue
        }));
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.SelectControl, {
          // Force re-mount on type change
          multiple: valueField.multiple || false,
          value: value,
          options: selectOptions,
          onChange: newValue => handleUpdate('value', newValue),
          placeholder: valueField.placeholder || ''
        }, fieldKey);
      case 'checkbox_group':
        const checkboxOptions = valueField.options || {};
        const currentValue = Array.isArray(value) ? value : [];
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
          className: "adpresso-checkbox-group",
          children: Object.entries(checkboxOptions).map(([cbValue, cbLabel]) => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.CheckboxControl, {
            label: cbLabel,
            checked: currentValue.includes(cbValue),
            onChange: isChecked => {
              const newValues = isChecked ? [...currentValue, cbValue] : currentValue.filter(v => v !== cbValue);
              handleUpdate('value', newValues);
            }
          }, cbValue))
        }, fieldKey);
      case 'text':
      default:
        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.TextControl, {
          // Force re-mount on type change
          value: value || '',
          onChange: newValue => handleUpdate('value', newValue),
          placeholder: valueField.placeholder || 'Enter value...'
        }, fieldKey);
    }
  };
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
    className: "adpresso-condition-row",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "adpresso-condition-part adpresso-condition-type",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.SelectControl, {
        value: type,
        options: Object.entries(availableConditions).map(([id, config]) => ({
          label: config.label,
          value: id
        })),
        onChange: newType => {
          const newTypeConfig = availableConditions[newType] || {};
          const newDefaultOperator = Object.keys(newTypeConfig.operators || {})[0] || '';
          onUpdate({
            ...condition,
            type: newType,
            operator: newDefaultOperator,
            value: ''
          });
        }
      })
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "adpresso-condition-part adpresso-condition-operator",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.SelectControl, {
        // Force re-mount on type change
        value: operator,
        options: operatorOptions,
        onChange: newOperator => handleUpdate('operator', newOperator)
      }, `${condition.id}-operator-${type}`)
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "adpresso-condition-part adpresso-condition-value",
      children: renderValueField()
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "adpresso-condition-actions",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Button, {
        isSmall: true,
        isDestructive: true,
        icon: "trash",
        onClick: onRemove,
        label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Remove Condition', 'adpresso')
      })
    })]
  });
};
const ConditionGroup = ({
  group,
  availableConditions,
  onUpdateGroup,
  onRemoveGroup,
  innerConnector
}) => {
  const handleAddCondition = () => {
    const defaultConditionType = Object.keys(availableConditions)[0] || 'user_role';
    const defaultConfig = availableConditions[defaultConditionType] || {};
    const defaultOperator = Object.keys(defaultConfig.operators || {
      'is': 'is'
    })[0];
    const newCondition = {
      id: generateUniqueId(),
      type: defaultConditionType,
      operator: defaultOperator,
      value: ''
    };
    const newConditions = [...group.conditions, newCondition];
    onUpdateGroup({
      ...group,
      conditions: newConditions
    });
  };
  const addButtonLabel = group.conditions.length === 0 ? (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('+ Add condition', 'adpresso') : `${(0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('+ Add', 'adpresso')} "${innerConnector}" ${(0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('condition', 'adpresso')}`;
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
    className: "adpresso-condition-group",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "adpresso-condition-group-body",
      children: group.conditions.map((condition, index) => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)(_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.Fragment, {
        children: [index > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
          className: "adpresso-inner-connector",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
            children: innerConnector
          })
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(ConditionRow, {
          condition: condition,
          availableConditions: availableConditions,
          onUpdate: updatedCondition => {
            const newConditions = [...group.conditions];
            newConditions[index] = updatedCondition;
            onUpdateGroup({
              ...group,
              conditions: newConditions
            });
          },
          onRemove: () => {
            const newConditions = group.conditions.filter((_, i) => i !== index);
            onUpdateGroup({
              ...group,
              conditions: newConditions
            });
          }
        })]
      }, condition.id || index))
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "adpresso-condition-group-footer",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Button, {
        variant: "secondary",
        onClick: handleAddCondition,
        children: addButtonLabel
      })
    })]
  });
};
const ConditionBuilder = () => {
  const {
    conditions: availableConditions = {}
  } = window.adpressoConditionBuilderData || {};
  const hiddenInput = document.getElementById('adpresso-conditions-json-input');
  const [conditionTree, setConditionTree] = (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useState)({
    outer_connector: 'AND',
    groups: [{
      id: generateUniqueId(),
      conditions: []
    }]
  });
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    if (hiddenInput && hiddenInput.value) {
      try {
        const loadedData = JSON.parse(hiddenInput.value);
        if (loadedData && Array.isArray(loadedData.groups)) {
          setConditionTree(loadedData);
        }
      } catch (e) {
        console.error('AdPresso Condition Builder: Could not parse initial data.', e);
      }
    }
  }, []);
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.useEffect)(() => {
    if (hiddenInput) {
      hiddenInput.value = JSON.stringify(conditionTree);
    }
  }, [conditionTree]);
  const handleAddGroup = () => {
    const newGroup = {
      id: generateUniqueId(),
      conditions: []
    };
    setConditionTree(prevTree => ({
      ...prevTree,
      groups: [...prevTree.groups, newGroup]
    }));
  };
  const outerConnector = conditionTree.outer_connector;
  const innerConnector = outerConnector === 'AND' ? 'or' : 'and';
  const outerConnectorText = outerConnector === 'AND' ? 'And' : 'Or';
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
    className: "adpresso-condition-builder",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "adpresso-condition-builder-header",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.SelectControl, {
        label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('Match', 'adpresso'),
        value: conditionTree.outer_connector,
        options: [{
          label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('all of the following groups (and)', 'adpresso'),
          value: 'AND'
        }, {
          label: (0,_wordpress_i18n__WEBPACK_IMPORTED_MODULE_2__.__)('any of the following groups (or)', 'adpresso'),
          value: 'OR'
        }],
        onChange: newConnector => setConditionTree({
          ...conditionTree,
          outer_connector: newConnector
        })
      })
    }), conditionTree.groups.map((group, groupIndex) => /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)(_wordpress_element__WEBPACK_IMPORTED_MODULE_0__.Fragment, {
      children: [groupIndex > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
        className: "adpresso-outer-connector",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
          children: outerConnectorText
        })
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(ConditionGroup, {
        group: group,
        availableConditions: availableConditions,
        innerConnector: innerConnector,
        onUpdateGroup: updatedGroup => {
          const newGroups = [...conditionTree.groups];
          newGroups[groupIndex] = updatedGroup;
          setConditionTree({
            ...conditionTree,
            groups: newGroups
          });
        },
        onRemoveGroup: () => {
          if (conditionTree.groups.length <= 1) {
            return;
          }
          const newGroups = conditionTree.groups.filter((_, i) => i !== groupIndex);
          setConditionTree({
            ...conditionTree,
            groups: newGroups
          });
        }
      })]
    }, group.id || groupIndex)), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "adpresso-condition-builder-actions",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_wordpress_components__WEBPACK_IMPORTED_MODULE_1__.Button, {
        variant: "primary",
        onClick: handleAddGroup,
        children: `+ Add "${outerConnectorText}" condition group`
      })
    })]
  });
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (ConditionBuilder);

/***/ }),

/***/ "./admin/assets/condition-builder/src/scss/main.scss":
/*!***********************************************************!*\
  !*** ./admin/assets/condition-builder/src/scss/main.scss ***!
  \***********************************************************/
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
/*!*****************************************************!*\
  !*** ./admin/assets/condition-builder/src/index.js ***!
  \*****************************************************/
__webpack_require__.r(__webpack_exports__);
/* harmony import */ var _scss_main_scss__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ./scss/main.scss */ "./admin/assets/condition-builder/src/scss/main.scss");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @wordpress/element */ "@wordpress/element");
/* harmony import */ var _wordpress_element__WEBPACK_IMPORTED_MODULE_1___default = /*#__PURE__*/__webpack_require__.n(_wordpress_element__WEBPACK_IMPORTED_MODULE_1__);
/* harmony import */ var _ConditionBuilder__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./ConditionBuilder */ "./admin/assets/condition-builder/src/ConditionBuilder.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react/jsx-runtime */ "react/jsx-runtime");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3___default = /*#__PURE__*/__webpack_require__.n(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__);
/**
 * AdPresso - Condition Builder Entry Point
 * ========================================
 *
 * This file is the entry point for the Condition Builder React application.
 * It finds the root DOM element rendered by PHP and mounts the main
 * <ConditionBuilder /> component into it.
 */





const rootElement = document.getElementById('adpresso-condition-builder-root');
if (rootElement) {
  // Use the `render` function from @wordpress/element to mount the app.
  (0,_wordpress_element__WEBPACK_IMPORTED_MODULE_1__.render)(/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(_ConditionBuilder__WEBPACK_IMPORTED_MODULE_2__["default"], {}), rootElement);
} else {
  // Log an error if the mount point is not found in the DOM.
  console.error('AdPresso Condition Builder: Could not find the root element #adpresso-condition-builder-root. App cannot be mounted.');
}
})();

/******/ })()
;
//# sourceMappingURL=index.js.map