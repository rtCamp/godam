describe( 'LifterLMS embed', () => {
	afterEach( () => {
		document.body.innerHTML = '';
		delete window.godamSettings;
		delete window.GoDAMPlayer;
	} );

	it( 'accepts player messages only from the GoDAM origin', () => {
		window.godamSettings = { apiBase: 'https://player.example.com' };
		window.GoDAMPlayer = jest.fn( () => ( { on: jest.fn() } ) );
		document.body.innerHTML = '<div class="llms-av-embed"><iframe src="https://player.example.com/web/embed/abc"></iframe></div>';

		jest.isolateModules( () => {
			require( './embed' );
		} );
		window.GoDAMLifterLMSEmbedIntegration.init();

		expect( window.GoDAMPlayer ).toHaveBeenCalledWith(
			document.querySelector( 'iframe' ),
			{ allowedOrigins: [ 'https://player.example.com' ] },
		);
	} );
} );
