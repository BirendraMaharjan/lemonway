/** Admin vendor
 * Check page:
 * https://santerris.local/wp-admin/admin.php?page=dokan-dashboard#/vendors/1
 *
 * Working path: src/Integrations/Dokan/Admin/VendorProfile.php
 *
 */
const { __ } = wp.i18n

jQuery( function ( $ ) {

	const $select = $( '.lemonway-sortable-select' );

	// Initialize WooCommerce SelectWoo
	$select.selectWoo();

	$select.on( 'select2:select', function ( e ) {

		const $this = $( this );
		const value = e.params.data.id;
		const values = $this.val() || [];

		// Move the selected value to the end.
		const order = values.filter( v => v !== value );
		order.push( value );

		// Reorder the option elements.
		order.forEach( function ( id ) {
			$this.find( 'option[value="' + id + '"]' ).appendTo( $this );
		} );

		// Update SelectWoo.
		$this.val( order ).trigger( 'change' );
	} );

	const $container = $select
		.next( '.select2-container' )
		.find( '.select2-selection__rendered' );

	$container.sortable( {
		items: '.select2-selection__choice',
		stop: function () {

			const order = [];

			$container.find( '.select2-selection__choice' ).each( function () {
				order.push( $( this ).data( 'data' ).id );
			} );

			order.forEach( function ( id ) {
				$select.find( 'option[value="' + id + '"]' ).appendTo( $select );
			} );

			$select.val( order ).trigger( 'change' );
		}
	} );

} );

window.wp.hooks.addFilter(
	'dokan-admin-vendor-tabs',
	'lemonway/add-lemonway-tab',
	function ( tabs, vendor ) {
		tabs.push( {
			name: 'my_custom_tab',
			title: __( 'Lemonway Details', 'lemonway' ),
			component: VendorSettingsTab,
			position: 10,
		} )

		return tabs
	},
)
const { useState, useEffect } = wp.element
const { Spinner } = wp.components

const VendorSettingsTab = ( { vendor } ) => {
	const [ html, setHtml ] = useState(
		__( 'loading...', 'lemonway' ),
	);

	const [ loading, setLoading ] = useState( false )

	const [ notice, setNotice ] = useState( {
		message: '',
		type: '',
	} );

	const loadVendorBlock = () => {
		setLoading( true )

		wp.apiFetch( {
			path: `/lemonway-dokan-admin-lemonway-details/v1/vendor-block?vendor_id=${ vendor.id }`,
		} ).then( ( res ) => {
			setHtml( res.html || '' )
		} ).catch( () => {
			setHtml( __( 'Failed to load Lemonway details.', 'lemonway' ) )
		} ).finally( () => {
			setLoading( false )
		} );
	}

	const scrollToNotice = () => {
		setTimeout( () => {
			const noticeElement = document.getElementById(
				'lemonway-notice'
			);

			if ( noticeElement ) {
				noticeElement.scrollIntoView( {
					behavior: 'smooth',
					block: 'center',
				} );
			}
		}, 100 );
	};

	useEffect( () => {
		loadVendorBlock()
	}, [ vendor.id ] );

	useEffect( () => {
		const form = document.getElementById(
			'lemonway-dokan-admin-lemonway-details',
		);

		if ( ! form ) {
			return
		}

		const handleSubmit = ( e ) => {
			e.preventDefault()

			const formData = new FormData( form )

			formData.append(
				'action',
				'lemonway_dokan_admin_lemonway_details',
			)
			formData.append( 'vendor_id', vendor.id )

			setNotice( {
				message: '',
				type: '',
			} );

			wp.apiFetch( {
				url: ajaxurl,
				method: 'POST',
				body: formData,
			} ).then( ( response ) => {
				setNotice( {
					message: response.data.message,
					type: response.success ? 'success' : 'danger',
				} );

				scrollToNotice();
			} ).catch( ( error ) => {
				setNotice( {
					message:
						error?.message ||
						__( 'Something went wrong.', 'lemonway' ),
					type: 'danger',
				} )
				scrollToNotice();
			} );
		}

		form.addEventListener( 'submit', handleSubmit );

		return () => {
			form.removeEventListener( 'submit', handleSubmit );
		}
	}, [ html, vendor.id ] );

	if ( loading ) {
		return (
			<div className="w-full rounded transition-all duration-300 border bg-white shadow p-6">
				<div className="lemonway-loading">
					<Spinner/>
					{ html }
				</div>
			</div>
		);
	}

	return (
		<div>
			{ notice.message && (
				<div
					id="lemonway-notice"
					className={ `dokan-alert dokan-alert-${ notice.type }` }
					style={ { marginBottom: '15px' } }
				>
					{ notice.message }
				</div>
			) }

			<div dangerouslySetInnerHTML={ { __html: html } }/>
		</div>
	)
}
