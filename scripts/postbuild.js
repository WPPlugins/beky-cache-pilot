const fs = require( 'fs' );
const path = require( 'path' );

const buildDir = path.join( __dirname, '..', 'assets', 'build' );

const renames = [
	[ 'style-dashboard.css', 'style-index.css' ],
	[ 'style-dashboard-rtl.css', 'style-index-rtl.css' ],
];

for ( const [ from, to ] of renames ) {
	const fromPath = path.join( buildDir, from );
	const toPath = path.join( buildDir, to );

	if ( fs.existsSync( fromPath ) ) {
		if ( fs.existsSync( toPath ) ) {
			fs.unlinkSync( toPath );
		}

		fs.renameSync( fromPath, toPath );
	}
}

const malformedDir = path.join( buildDir, 'style-.' );

if ( fs.existsSync( malformedDir ) ) {
	fs.rmSync( malformedDir, { recursive: true, force: true } );
}
