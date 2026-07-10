/**
 * Interactivity API store for the docs chatbot widget (core AI Client demo).
 *
 * Stateless protocol: every request carries the full visible history; the
 * server holds nothing between turns.
 */
import { store, getElement } from '@wordpress/interactivity';

const { state } = store( 'docsChatbotAiClient', {
	actions: {
		toggle() {
			state.open = ! state.open;
		},
		updateInput( event ) {
			state.input = event.target.value;
		},
		*send( event ) {
			event.preventDefault();

			const text = state.input.trim();
			if ( ! text || state.sending ) {
				return;
			}

			// Snapshot history before adding the new message: the `message`
			// field carries the current turn.
			const history = state.messages
				.filter( ( msg ) => ! msg.isError )
				.map( ( msg ) => ( {
					role: msg.isUser ? 'user' : 'assistant',
					text: msg.text,
				} ) );

			state.input = '';
			state.messages.push( makeMessage( { isUser: true, text } ) );
			state.sending = true;

			try {
				const response = yield fetch( state.restUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': state.nonce,
					},
					body: JSON.stringify( { message: text, history } ),
				} );
				const data = yield response.json();

				if ( ! response.ok ) {
					throw new Error( data?.message || `HTTP ${ response.status }` );
				}

				state.messages.push(
					makeMessage( { text: data.reply, sources: data.sources } )
				);
			} catch ( error ) {
				state.messages.push(
					makeMessage( { text: `⚠️ ${ error.message }`, isError: true } )
				);
			} finally {
				state.sending = false;
			}
		},
	},
	callbacks: {
		scrollToBottom() {
			// Reading `length` subscribes this callback to list changes.
			if ( state.messages.length ) {
				const { ref } = getElement();
				ref.scrollTop = ref.scrollHeight;
			}
		},
	},
} );

let counter = 0;

function makeMessage( { text, isUser = false, isError = false, sources = [] } ) {
	return {
		id: `msg-${ ++counter }-${ Date.now() }`,
		text,
		isUser,
		isError,
		sources,
		hasSources: sources.length > 0,
	};
}
