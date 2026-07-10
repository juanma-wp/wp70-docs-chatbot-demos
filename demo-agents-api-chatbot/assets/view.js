/**
 * Interactivity API store for the docs chatbot widget (Agents API demo).
 *
 * Stateful protocol: the Agents API keeps the conversation transcript
 * server-side; the client only threads the session_id between turns.
 */
import { store, getElement } from '@wordpress/interactivity';

const { state } = store( 'docsChatbotAgentsApi', {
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

			state.input = '';
			state.messages.push( makeMessage( { isUser: true, text } ) );
			state.sending = true;

			try {
				const body = { agent: state.agent, message: text };
				if ( state.sessionId ) {
					body.session_id = state.sessionId;
				}

				const response = yield fetch( state.restUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': state.nonce,
					},
					body: JSON.stringify( body ),
				} );
				const data = yield response.json();

				if ( ! response.ok ) {
					throw new Error( data?.message || `HTTP ${ response.status }` );
				}

				// Canonical agents/chat output: { session_id, reply, messages, completed, metadata }.
				if ( data.session_id ) {
					state.sessionId = data.session_id;
				}

				state.messages.push(
					makeMessage( { text: data.reply || '(empty reply)' } )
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

function makeMessage( { text, isUser = false, isError = false } ) {
	return {
		id: `msg-${ ++counter }-${ Date.now() }`,
		text,
		isUser,
		isError,
	};
}
