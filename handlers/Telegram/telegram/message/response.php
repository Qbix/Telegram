<?php
	
function Telegram_telegram_message_response($params)
{
    // default behavior, but an app can override it in its own handler
	$appId = $params['appId'];
	$chatId = Telegram_Bot::chatIdForReply($params);
	$text = Q_Text::get('Telegram/content');
	$user = Users::loggedInUser();
	$userId = $user ? $user->id : '';
	list($resolvedAppId, $info) = Users::appInfo('telegram', $appId);

	if (!Q::startsWith(Q::ifset($params, 'update', 'message', 'text', ''), '/start ')) {
		return;
	}

	// Telegram::$startParam can be null here; explode() on null is deprecated
	// in PHP 8.1, and the old code also unpacked a 4-element explode into 2.
	$startParam = (string)Telegram::$startParam;
	$parts = explode('-', $startParam, 2);
	$type = Q::ifset($parts, 0, '');
	$token = Q::ifset($parts, 1, '');

	$botUrl = null;
	if ($token !== ''
	and !empty($info['startapp'])
	and !empty($info['botUsername'])) {
		$botUrl = Q_Links::telegram('@'.$info['botUsername'], '', array(
			'startapp' => "invite-$token"
		));
	}
	$appRootUrl = Q_Config::expect('Q', 'web', 'appRootUrl');

	if ($type === 'intent') {
		// fallback order is:
		// * info.url,
		// * botUrl,
		// * Q web appRootUrl
		$app = Q::app();
		$url = Q_Uri::url(Q::ifset($info, 'url',
			Q_Config::get('Users', 'uris', "$app/afterActivate",
				$botUrl ? $botUrl : $appRootUrl
			)
		));
		if (Users::$intent) {
			$querystring = http_build_query(array(
				'Q.Users.intent' => Users::$intent->token,
				'Q.Users.userId' => Users::$intent->userId
			), '', '&');
			$url = Q_Uri::fixUrl("$url?$querystring");
		}
		$button = array('text' => $text['private']['authenticated']['OrContinueInsideTelegram']);
		if (!empty($info['intentapp']) && !empty($info['botUsername'])
		and Q::startsWith($url, $appRootUrl)) {
			// Launch Mini App inside Telegram
			$button['web_app'] = $startParam;
		} else {
			// Fallback: open URL in browser
			$button['url'] = $url;
		}
		Telegram_Bot::sendMessage($appId, $chatId, Q::interpolate(
			$text['private']['authenticated']['BackToBrowser'], compact('url')
		), array(
			'parse_mode' => 'HTML',
			'reply_markup' => array(
				'inline_keyboard' => array(
					array($button)
				)
			)
		));
		return;
	}

	if ($type !== 'invite') {
		return;
	}

	// The invite was NOT accepted during authentication any more --
	// Users_ExternalFrom_Telegram parks the token and lets the shared
	// decision function decide. Ask here if consent is still needed.
	$invite = Streams_Invite::fromToken($token);
	$stream = $invite ? Streams_Stream::fetch(
		$userId, $invite->publisherId, $invite->streamName
	) : null;

	if ($invite and $stream and $invite->state === 'pending'
	and !Streams_Invite::shouldAutoAccept($invite, $stream, $user)) {
		Telegram_Bot::sendMessage($appId, $chatId,
			Telegram::inviteConsentText($invite, $stream, $user), array(
				'parse_mode' => 'HTML',
				'reply_markup' => array(
					'inline_keyboard' => array(array(
						array(
							'text' => Q::ifset($text, 'private', 'invite', 'Accept', 'Accept'),
							'callback_data' => "streamsInvite-accept-$token"
						),
						array(
							'text' => Q::ifset($text, 'private', 'invite', 'Decline', 'Decline'),
							'callback_data' => "streamsInvite-decline-$token"
						)
					))
				)
			)
		);
		return;
	}

	// Auto-accepted (or already accepted): just hand them the way in.
	// fallback order is:
	// * info.url,
	// * Streams/invite.appUrl,
	// * botUrl,
	// * Q web appRootUrl
	$sessionInvite = Q::ifset($_SESSION, 'Streams', 'invite', null);
	$url = Q_Uri::url(Q::ifset($info, 'url',
		Q::ifset($sessionInvite, 'appUrl', $botUrl ? $botUrl : $appRootUrl)
	));
	if ($sessionInvite) {
		$querystring = http_build_query(array(
			'Q.Streams.token' => $token,
			'Q.Streams.invitingUserId' => $sessionInvite['invitingUserId'],
			'Q.Streams.userId' => $userId
		), '', '&');
		$url = Q_Uri::fixUrl("$url?$querystring");
	}
	$button = array('text' => $text['private']['invite']['YouCanNowEnterInside']);
	if (!empty($info['inviteapp']) && !empty($info['botUsername'])
	and Q::startsWith($url, $appRootUrl)) {
		// Launch Mini App inside Telegram
		$button['web_app'] = $startParam;
	} else {
		// Fallback: open URL in browser
		$button['url'] = $url;
	}
	Telegram_Bot::sendMessage($appId, $chatId, Q::interpolate(
		$text['private']['invited']['Approved'], compact('url')
	), array(
		'parse_mode' => 'HTML',
		'reply_markup' => array(
			'inline_keyboard' => array(
				array($button)
			)
		)
	));
}
