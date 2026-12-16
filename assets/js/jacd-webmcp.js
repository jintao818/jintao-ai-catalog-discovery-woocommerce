/**
 * JACD Browser WebMCP Bridge (Vanilla JS, zero dependencies).
 *
 * Registers structured read-only WooCommerce tools when the browser exposes
 * WebMCP (document.modelContext or navigator.modelContext).
 */
( function () {
	'use strict';

	var config = window.jacdConfig || {};
	if ( ! config.restUrl ) {
		return;
	}

	var registeredNames = [];

	function getModelContext() {
		if ( typeof document !== 'undefined' && document.modelContext && typeof document.modelContext.registerTool === 'function' ) {
			return document.modelContext;
		}
		if ( typeof navigator !== 'undefined' && navigator.modelContext && typeof navigator.modelContext.registerTool === 'function' ) {
			return navigator.modelContext;
		}
		return null;
	}

	function toMcpResponse( payload, isError ) {
		var result = {
			content: [
				{
					type: 'text',
					text: typeof payload === 'string' ? payload : JSON.stringify( payload )
				}
			]
		};
		if ( isError ) {
			result.isError = true;
		}
		return result;
	}

	async function fetchJson( path, params ) {
		var url = new URL( path.replace( /^\/+/, '' ), config.restUrl );
		if ( params && typeof params === 'object' ) {
			Object.keys( params ).forEach( function ( key ) {
				var val = params[ key ];
				if ( val !== undefined && val !== null && val !== '' ) {
					url.searchParams.set( key, String( val ) );
				}
			} );
		}

		try {
			var res = await fetch( url.toString(), {
				method: 'GET',
				credentials: 'same-origin',
				headers: {
					'Accept': 'application/json',
					'X-JACD-Client': 'webmcp'
				}
			} );

			var data = await res.json();
			if ( ! res.ok ) {
				return toMcpResponse(
					{ error: ( data && data.message ) ? data.message : 'Request failed', status: res.status },
					true
				);
			}
			return toMcpResponse( data, false );
		} catch ( err ) {
			return toMcpResponse(
				{ error: err && err.message ? err.message : 'Network error while contacting JACD API.' },
				true
			);
		}
	}

	var maxPerPage = Number( config.maxPerPage ) || 25;

	var tools = [
		{
			name: 'jacd_search_products',
			description: 'Search published products in ' + ( config.storeName || 'this WooCommerce store' ) + ' by keyword, category slug, price range, or stock availability.',
			annotations: { readOnlyHint: true },
			inputSchema: {
				type: 'object',
				properties: {
					q: { type: 'string', description: 'Keyword search phrase.' },
					category: { type: 'string', description: 'WooCommerce product category slug.' },
					min_price: { type: 'number', minimum: 0, description: 'Minimum price filter.' },
					max_price: { type: 'number', minimum: 0, description: 'Maximum price filter.' },
					in_stock: { type: 'boolean', description: 'Set true to return only in-stock items.' },
					orderby: {
						type: 'string',
						enum: [ 'date', 'price', 'price-desc', 'popularity', 'rating', 'title' ],
						description: 'Result sort order.'
					},
					page: { type: 'integer', minimum: 1, maximum: 100, description: 'Page number.' },
					per_page: { type: 'integer', minimum: 1, maximum: maxPerPage, description: 'Items per page (max ' + maxPerPage + ').' }
				}
			},
			execute: async function ( input ) {
				var args = input && typeof input === 'object' ? input : {};
				return fetchJson( 'products/search', {
					q: args.q,
					category: args.category,
					min_price: args.min_price,
					max_price: args.max_price,
					in_stock: args.in_stock,
					orderby: args.orderby,
					page: args.page,
					per_page: args.per_page
				} );
			}
		},
		{
			name: 'jacd_get_product_details',
			description: 'Get full public product details, pricing, stock status, attributes, and variations by WooCommerce product ID (defaults to the currently viewed product page).',
			annotations: { readOnlyHint: true },
			inputSchema: {
				type: 'object',
				properties: {
					product_id: { type: 'integer', minimum: 1, description: 'Published WooCommerce product ID.' }
				}
			},
			execute: async function ( input ) {
				var args = input && typeof input === 'object' ? input : {};
				var id = parseInt( args.product_id || config.currentProductId || 0, 10 );
				if ( ! Number.isInteger( id ) || id <= 0 ) {
					return toMcpResponse( { error: 'A valid positive integer product_id is required.' }, true );
				}
				return fetchJson( 'products/' + id );
			}
		},
		{
			name: 'jacd_get_store_info',
			description: 'Get storefront metadata, currency, policies, top product categories, and llms.txt discovery URLs.',
			annotations: { readOnlyHint: true },
			inputSchema: {
				type: 'object',
				properties: {}
			},
			execute: async function () {
				return fetchJson( 'store-info' );
			}
		}
	];

	function registerSingleTool( modelContext, toolDef ) {
		if ( ! modelContext || ! toolDef || ! toolDef.name || typeof toolDef.execute !== 'function' ) {
			return false;
		}
		if ( registeredNames.indexOf( toolDef.name ) !== -1 ) {
			return false;
		}
		try {
			modelContext.registerTool( toolDef );
			registeredNames.push( toolDef.name );
			return true;
		} catch ( err ) {
			return false;
		}
	}

	// Extensible public hook for custom storefront tools and custom extensions.
	if ( typeof document !== 'undefined' && typeof CustomEvent === 'function' ) {
		document.dispatchEvent(
			new CustomEvent( 'jacd:register_tools', {
				detail: {
					tools: tools,
					config: config,
					fetchJson: fetchJson,
					toMcpResponse: toMcpResponse
				}
			} )
		);
	}

	var modelContext = getModelContext();
	if ( modelContext ) {
		tools.forEach( function ( toolDef ) {
			registerSingleTool( modelContext, toolDef );
		} );
	}

	window.jacdBridge = {
		version: config.version || '1.0.0',
		isSupported: function () {
			return getModelContext() !== null;
		},
		getRegisteredTools: function () {
			return registeredNames.slice();
		},
		registerExtraTool: function ( toolDef ) {
			return registerSingleTool( getModelContext(), toolDef );
		}
	};
}() );
