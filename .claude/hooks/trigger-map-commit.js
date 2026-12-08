/**
 * PostToolUse hook on Bash and PowerShell: after a `git commit`, puts the testbed and manual steps
 * for that commit's files into the agent's context. The git pre-commit hook prints the same steps,
 * but the `rtk` command rewrite drops a successful commit's hook output. Never blocks.
 */
'use strict';

const path = require( 'path' );
const { root, gitFiles, manualSteps, codeChanged } = require( '../../tools/triggers/match.js' );

// `git commit` at the start of the command or after a separator; a separator inside quotes counts too.
const COMMIT = /(?:^|[;&|({\n])\s*(?:rtk\s+)?git\s+(?:(?:-c\s+\S+|-C\s+("[^"]*"|'[^']*'|\S+))\s+)*commit\b/;

try {
	const input = JSON.parse( require( 'fs' ).readFileSync( 0, 'utf8' ) );
	const found = COMMIT.exec( String( input.tool_input.command || '' ) );
	if ( found ) {
		// shortcut: reads HEAD of the `-C` folder or the session's, so a `cd` inside the command is not
		// followed, and a commit that made nothing in a successful command repeats the previous one.
		const cwd = path.resolve( input.cwd || root, ( found[ 1 ] || '' ).replace( /^["']|["']$/g, '' ) );
		const files = gitFiles( [ 'diff-tree', '--root', '--no-commit-id', '-r', '--diff-merges=first-parent', 'HEAD' ], cwd );
		const steps = manualSteps( codeChanged( files, 'HEAD^1', 'HEAD', cwd ), 'HEAD^1', 'HEAD', cwd );
		if ( steps ) {
			console.log( JSON.stringify( { hookSpecificOutput: {
				hookEventName: 'PostToolUse',
				additionalContext: 'Testbed and manual steps for the files in the latest commit:\n\n' + steps,
			} } ) );
		}
	}
} catch ( e ) {
	// Advisory: input or a repository it cannot read means nothing to say.
}
