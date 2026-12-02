<?php

namespace App\Command;

use App\Enum\LogChannel;
use App\Log\SystemLogger;
use App\Transaction\MempoolHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WebSocket\Client;
use WebSocket\Exception\ConnectionTimeoutException;
use WebSocket\Exception\ExceptionInterface as WebSocketException;
use WebSocket\Message\Text;

/**
 * Довгоживучий процес (сервіс socket у compose): слухає mempool через ws.blockchain.info
 * і записує вхідні транзакції на наші адреси одразу, не чекаючи опитування.
 */
#[AsCommand('app:blockchain:socket', 'Слухає нові транзакції BTC через ws.blockchain.info')]
final class BlockchainSocketCommand implements SignalableCommandInterface
{
    private const string URL = 'wss://ws.blockchain.info/inv';
    private const int READ_TIMEOUT = 30;
    private const int RECONNECT_DELAY = 5;

    private bool $stop = false;

    public function __construct(
        private readonly MempoolHandler $handler,
        private readonly SystemLogger $logger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Завершитись через N секунд (0 — працювати безкінечно)')] int $timeLimit = 0,
    ): int {
        $until = $timeLimit > 0 ? time() + $timeLimit : null;
        $io->writeln('Адрес для відстеження: '.$this->handler->refresh(true));

        while (!$this->stop && (null === $until || time() < $until)) {
            try {
                $this->listen($io, $until);
            } catch (WebSocketException $e) {
                $this->logger->warning(LogChannel::Providers, 'Websocket blockchain.info: '.$e->getMessage());
                $io->warning('З\'єднання втрачено: '.$e->getMessage().'. Перепідключення...');
                sleep(self::RECONNECT_DELAY);
            }
        }

        return Command::SUCCESS;
    }

    private function listen(SymfonyStyle $io, ?int $until): void
    {
        $client = new Client(self::URL);
        $client->setTimeout(self::READ_TIMEOUT);
        $client->text(json_encode(['op' => 'unconfirmed_sub']));
        $io->writeln('Підключено до '.self::URL);

        $received = 0;
        $found = 0;
        $reportAt = time() + 60;
        try {
            while (!$this->stop && (null === $until || time() < $until)) {
                try {
                    $message = $client->receive();
                } catch (ConnectionTimeoutException) {
                    $client->ping(); // тиша: перевіряємо, що з'єднання живе
                    continue;
                }
                if (!$message instanceof Text) {
                    continue;
                }
                ++$received;
                $found += $this->handler->handle($message->getContent());

                if (time() >= $reportAt) {
                    $io->writeln(\sprintf('[%s] транзакцій у mempool: %d, наших надходжень: %d', date('H:i:s'), $received, $found));
                    $reportAt = time() + 60;
                }
            }
        } finally {
            if ($client->isConnected()) {
                $client->close();
            }
        }
    }

    public function getSubscribedSignals(): array
    {
        // Без розширення pcntl сигнали не перехоплюються: docker stop просто завершить процес
        return \defined('SIGTERM') ? [\SIGINT, \SIGTERM] : [];
    }

    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        $this->stop = true;

        return false; // завершитись після поточного повідомлення
    }
}
