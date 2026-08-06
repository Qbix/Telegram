<?php

/**
 * Handles the inline-keyboard buttons the bot sends when an invite needs
 * explicit consent. callback_data is "streamsInvite-accept-$token" or
 * "streamsInvite-decline-$token".
 *
 * This is the bot-only equivalent of the Accept / Decline buttons in
 * Streams/templates/invited/complete -- same decision, same server-side
 * effect, rendered as a message instead of a dialog. It exists so that a
 * bot without a Mini App does not have to auto-accept on the user's behalf.
 */
function Telegram_telegram_callback_query_response($params)
{
	$appId = $params['appId'];
	$update = $params['update'];
	$query = $update['callback_query'];
	$data = Q::ifset($query, 'data', '');
	$text = Q_Text::get('Telegram/content');

	if (!Q::startsWith($data, 'streamsInvite-')) {
		return null; // let other handlers, or notFound, deal with it
	}

	$parts = explode('-', $data, 3);
	if (count($parts) < 3) {
		return null;
	}
	list($prefix, $verb, $token) = $parts;

	$chatId = Telegram_Bot::chatIdForReply($params);
	$invite = Streams_Invite::fromToken($token);

	if (!$invite or $invite->state !== 'pending') {
		Telegram_Bot::answerCallbackQuery($appId, $query['id'], array(
			'text' => Q::ifset($text, 'private', 'invite', 'NoLongerPending',
				'That invitation is no longer pending.')
		));
		return true;
	}

	$user = Users::loggedInUser();
	if (!$user) {
		Telegram_Bot::answerCallbackQuery($appId, $query['id'], array(
			'text' => Q::ifset($text, 'private', 'invite', 'PleaseStartAgain',
				'Please tap the link again to continue.')
		));
		return true;
	}

	// Fetch WITHOUT access filtering. The invitee has no read access yet --
	// granting it is what accept() does -- so fetching as them returns null,
	// and this used to bail out silently after they tapped Accept.
	$stream = Streams_Stream::fetch(
		null, $invite->publisherId, $invite->streamName
	);
	if (!$stream) {
		return true;
	}

	// A personal invite names its recipient, and accept() honours that name
	// regardless of who pressed. Telegram messages get forwarded, and inline
	// keyboards travel with them, so check that the presser is the invitee.
	if ($invite->userId and $invite->userId !== $user->id) {
		Telegram_Bot::answerCallbackQuery($appId, $query['id'], array(
			'text' => Q::ifset($text, 'private', 'invite', 'NotYours',
				'That invitation was for someone else.')
		));
		return true;
	}

	if ($verb === 'decline') {
		$invite->decline();
		$reply = Q::ifset($text, 'private', 'invite', 'Declined', 'Okay, declined.');
	} else {
		$invite->accept(array('access' => true, 'subscribe' => true));
		Streams::inviteResolved($invite, $stream, $user, true);
		$reply = Q::interpolate(
			Q::ifset($text, 'private', 'invite', 'Accepted', "You've joined {{title}}."),
			array('title' => $stream->title)
		);
	}

	Telegram_Bot::answerCallbackQuery($appId, $query['id'], array('text' => $reply));
	Telegram_Bot::sendMessage($appId, $chatId, $reply, array('parse_mode' => 'HTML'));
	unset($_SESSION['Streams']['inviteFollowedToken']);
	return true;
}
