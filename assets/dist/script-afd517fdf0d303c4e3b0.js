/*
 * ATTENTION: The "eval" devtool has been used (maybe by default in mode: "development").
 * This devtool is neither made for production nor for readable output files.
 * It uses "eval()" calls to create a separate source file in the browser devtools.
 * If you are trying to read the output file, select a different devtool (https://webpack.js.org/configuration/devtool/)
 * or disable the default devtool with "devtool: false".
 * If you are looking for production-ready output files, see mode: "production" (https://webpack.js.org/configuration/mode/).
 */
/******/ (() => { // webpackBootstrap
/******/ 	var __webpack_modules__ = ({

/***/ "./src/main.js"
/*!*********************!*\
  !*** ./src/main.js ***!
  \*********************/
() {

eval("{window.addEventListener('alpine:init', () => {\n  const Alpine = window.Alpine || {};\n  const cardanoPress = window.cardanoPress || {};\n  Alpine.data('cardanoPressStakePools', () => ({\n    isProcessing: false,\n    transactionHash: '',\n    async init() {\n      console.log('CardanoPress Stake Pools ready!');\n    },\n    async handleDelegation(poolId) {\n      this.transactionHash = '';\n      cardanoPress.api.addNotice({\n        id: 'delegation',\n        type: 'info',\n        text: 'Processing...'\n      });\n      this.isProcessing = true;\n      const response = await cardanoPress.wallet.delegationTx(poolId);\n      cardanoPress.api.removeNotice('delegation');\n      if (response.success) {\n        this.transactionHash = response.data;\n        cardanoPress.api.addNotice({\n          type: 'info',\n          text: 'Delegation successful'\n        });\n      } else {\n        cardanoPress.api.addNotice({\n          type: 'warning',\n          text: response.data\n        });\n      }\n      this.isProcessing = false;\n    }\n  }));\n});\n\n//# sourceURL=webpack://ronin-universe/./src/main.js?\n}");

/***/ }

/******/ 	});
/************************************************************************/
/******/ 	
/******/ 	// startup
/******/ 	// Load entry module and return exports
/******/ 	// This entry module can't be inlined because the eval devtool is used.
/******/ 	let __webpack_exports__ = {};
/******/ 	__webpack_modules__["./src/main.js"]();
/******/ 	
/******/ })()
;