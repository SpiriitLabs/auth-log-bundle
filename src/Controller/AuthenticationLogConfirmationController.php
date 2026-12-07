<?php

/*
 * This file is part of the spiriitlabs/auth-log-bundle package.
 * Copyright (c) SpiriitLabs <https://www.spiriit.com/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Spiriit\Bundle\AuthLogBundle\Controller;

use Spiriit\Bundle\AuthLogBundle\Confirmation\ConfirmationAction;
use Spiriit\Bundle\AuthLogBundle\Disavowal\DisavowalReactionExecutor;
use Spiriit\Bundle\AuthLogBundle\Entity\ConfirmableAuthenticationLogInterface;
use Spiriit\Bundle\AuthLogBundle\Listener\AuthenticationLogConfirmationEvent;
use Spiriit\Bundle\AuthLogBundle\Listener\AuthenticationLogEvents;
use Spiriit\Bundle\AuthLogBundle\Repository\ConfirmableAuthenticationLogRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Environment;

final readonly class AuthenticationLogConfirmationController
{
    public function __construct(
        private UriSigner $uriSigner,
        private ConfirmableAuthenticationLogRepositoryInterface $confirmableAuthenticationLogRepository,
        private EventDispatcherInterface $eventDispatcher,
        private Environment $twig,
        private ?DisavowalReactionExecutor $disavowalReactionExecutor = null,
    ) {
    }

    public function __invoke(Request $request, ConfirmationAction $action, string $token): Response
    {
        // Before the signature: since Symfony 7.1, checkRequest() also rejects an expired link.
        if ($this->isExpired($request)) {
            return $this->render('expired', Response::HTTP_FORBIDDEN);
        }

        if (!$this->uriSigner->checkRequest($request)) {
            return $this->render('invalid', Response::HTTP_FORBIDDEN);
        }

        $authenticationLog = $this->confirmableAuthenticationLogRepository->findOneByConfirmationToken($token);

        if (null === $authenticationLog) {
            return $this->render('not_found', Response::HTTP_NOT_FOUND);
        }

        if (!$authenticationLog->isPending()) {
            return $this->render('already_reviewed');
        }

        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->renderConfirmationForm($action, $authenticationLog);
        }

        $this->review($authenticationLog, $action);

        return $this->render(ConfirmationAction::ACKNOWLEDGE === $action ? 'acknowledged' : 'disavowed');
    }

    private function review(ConfirmableAuthenticationLogInterface $authenticationLog, ConfirmationAction $action): void
    {
        match ($action) {
            ConfirmationAction::ACKNOWLEDGE => $authenticationLog->acknowledge(),
            ConfirmationAction::DISAVOW => $authenticationLog->disavow(),
        };

        $this->confirmableAuthenticationLogRepository->save($authenticationLog);

        if (ConfirmationAction::DISAVOW === $action) {
            $this->disavowalReactionExecutor?->execute($authenticationLog);
        }

        $this->eventDispatcher->dispatch(
            new AuthenticationLogConfirmationEvent($authenticationLog),
            ConfirmationAction::ACKNOWLEDGE === $action
                ? AuthenticationLogEvents::LOGIN_ACKNOWLEDGED
                : AuthenticationLogEvents::LOGIN_DISAVOWED,
        );
    }

    private function isExpired(Request $request): bool
    {
        $expires = $request->query->getInt('expires');

        return 0 === $expires || $expires < time();
    }

    private function renderConfirmationForm(ConfirmationAction $action, ConfirmableAuthenticationLogInterface $authenticationLog): Response
    {
        return new Response($this->twig->render('@SpiriitAuthLog/confirmation/show.html.twig', [
            'action' => $action->value,
            'authenticationLog' => $authenticationLog,
        ]));
    }

    private function render(string $outcome, int $status = Response::HTTP_OK): Response
    {
        return new Response(
            $this->twig->render('@SpiriitAuthLog/confirmation/result.html.twig', ['outcome' => $outcome]),
            $status,
        );
    }
}
