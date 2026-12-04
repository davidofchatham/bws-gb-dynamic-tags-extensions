/**
 * PostToolUse hook on Bash and PowerShell: after a `git commit`, puts the testbed and manual steps
 * for that commit's files into the agent's context. The git pre-commit hook prints the same steps,
 * but the `rtk` command rewrite drops a successful commit's hook output. Never blocks.
 */
'use strict';

const path = require( 'path' );
const { root, gitFiles, manualSteps } = require( '../../tools/triggers/match.js' );

// `git commit` where a command starts, so the words inside a quoted argument do not count.
const COMMIT = /(?:^|[;&|({\n])\s*(?:rtk\s+)?git\s+(?:-C\s+("[^"]*"|'[^']*'|\S+)\s+)?commit\b/;

try {
	const input = JSON.parse( require( 'fs' ).readFileSync( 0, 'utf8' ) );
	const found = COMMIT.exec( String( input.tool_input.command || '' ) );
	if ( found ) {
		// shortcut: reads HEAD of the `-C` folder or the session's; a `cd` inside the command is not followed.
		const cwd = path.resolve( input.cwd || root, ( found[ 1 ] || '' ).replace( /^["']|["']$/g, '' ) );
		const steps = manualSteps( gitFiles( [ 'diff-tree', '--root', '--no-commit-id', '-r', 'HEAD' ], cwd ) );
		if ( steps ) {
			console.log( JSON.stringify( { hookSpecificOutput: {
				hookEventName: 'PostToolUse',
				additionalContext: 'Testbed and manual steps for the files in the commit just made:\n\n' + steps,
			} } ) );
		}
	}
} catch ( e ) {
	// Advisory: input or a repository it cannot read means nothing to say.
}
