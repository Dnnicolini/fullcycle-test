<?php

declare(strict_types=1);

namespace App\Command;

use App\Security\DashboardUser;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/** @phpstan-type SeedUser array{username: non-empty-string, password: string, hash: string, canRead: bool, enabled: bool} */
#[AsCommand(name: 'app:seed-users', description: 'Cria os usuários configurados para o painel preservando os existentes.')]
final class SeedUsersCommand extends Command
{
    public function __construct(
        private readonly Connection $database,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly string $operator,
        #[\SensitiveParameter] private readonly string $operatorPassword,
        #[\SensitiveParameter] private readonly string $operatorPasswordHash,
        #[\SensitiveParameter] private readonly string $readerPassword,
        #[\SensitiveParameter] private readonly string $legacyUsers,
        private readonly bool $allowPasswordUpdate = false,
        private readonly bool $enableOperatorOrderManagement = false,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('username', InputArgument::OPTIONAL, 'Cria apenas o usuário escolhido.');
        $this->addOption('list', null, InputOption::VALUE_NONE, 'Lista os usuários configurados no seed sem consultar o banco.');
        $this->addOption('update-password', null, InputOption::VALUE_NONE, 'Atualiza a senha de um usuário existente no ambiente local.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $username = $input->getArgument('username');
            $list = $input->getOption('list');
            $updatePassword = $input->getOption('update-password');
            if ($updatePassword && !$this->allowPasswordUpdate) {
                throw new \InvalidArgumentException('A atualização de senha pelo seed está desabilitada neste ambiente.');
            }
            if ($updatePassword && (!is_string($username) || $list)) {
                throw new \InvalidArgumentException('Informe apenas um usuário e retire --list para atualizar a senha.');
            }

            $users = $this->configuredUsers();
            if (is_string($username)) {
                $key = strtolower($username);
                if (!isset($users[$key])) {
                    throw new \InvalidArgumentException('O usuário escolhido está ausente na configuração do seed.');
                }
                if ($updatePassword) {
                    $updated = $this->updatePassword($users[$key]);
                    $output->writeln($updated ? 'Senha atualizada.' : 'A senha configurada já está em uso.');

                    return Command::SUCCESS;
                }
                $users = [$key => $users[$key]];
            }

            if ($list) {
                foreach ($users as $user) {
                    $output->writeln($user['username'], OutputInterface::OUTPUT_RAW);
                }

                return Command::SUCCESS;
            }

            if ($users === []) {
                throw new \InvalidArgumentException('Configure ao menos um usuário e sua credencial para executar o seed.');
            }

            $created = $this->saveUsers($users);
        } catch (\JsonException) {
            $output->writeln('<error>O JSON de DASHBOARD_DEMO_USERS é inválido.</error>');

            return Command::INVALID;
        } catch (\InvalidArgumentException $exception) {
            $output->writeln($exception->getMessage(), OutputInterface::OUTPUT_RAW);

            return Command::INVALID;
        }

        $output->writeln(sprintf('Seed concluído. %d usuários criados, %d já existentes.', $created, count($users) - $created));

        return Command::SUCCESS;
    }

    /** @return array<array-key, SeedUser> */
    private function configuredUsers(): array
    {
        $users = [];
        if ($this->operator !== '' || $this->operatorPassword !== '' || $this->operatorPasswordHash !== '') {
            $username = self::validateUsername($this->operator);
            $users[strtolower($username)] = [
                'username' => $username,
                'password' => $this->operatorPassword,
                'hash' => $this->operatorPasswordHash,
                'canRead' => true,
                'enabled' => true,
            ];
        }

        $legacy = json_decode($this->legacyUsers !== '' ? $this->legacyUsers : '{}', flags: JSON_THROW_ON_ERROR);
        if ($legacy !== [] && !$legacy instanceof \stdClass) {
            throw new \InvalidArgumentException('DASHBOARD_DEMO_USERS deve conter um objeto com as contas a importar.');
        }

        $legacyKeys = [];
        foreach ($legacy instanceof \stdClass ? get_object_vars($legacy) : [] as $name => $attributes) {
            $username = self::validateUsername((string) $name);
            $key = strtolower($username);
            if (isset($legacyKeys[$key])) {
                throw new \InvalidArgumentException('Há usuários repetidos em DASHBOARD_DEMO_USERS.');
            }
            $legacyKeys[$key] = true;
            if (!$attributes instanceof \stdClass || !is_string($attributes->password ?? null) || !is_array($attributes->roles ?? [])) {
                throw new \InvalidArgumentException('Cada conta legada precisa de um hash de senha e uma lista de papéis, quando informada.');
            }
            $enabled = $attributes->enabled ?? true;
            if (!is_bool($enabled)) {
                throw new \InvalidArgumentException('O campo enabled de uma conta legada deve ser booleano.');
            }

            $users[$key] ??= [
                'username' => $username,
                'password' => '',
                'hash' => $attributes->password,
                'canRead' => in_array('ROLE_DASHBOARD_READER', $attributes->roles ?? [], true),
                'enabled' => $enabled,
            ];
        }

        if ($this->readerPassword !== '') {
            $users['leitor'] ??= [
                'username' => 'leitor',
                'password' => $this->readerPassword,
                'hash' => '',
                'canRead' => true,
                'enabled' => true,
            ];
        }

        return $users;
    }

    /** @return non-empty-string */
    private static function validateUsername(string $username): string
    {
        if ($username === '' || !mb_check_encoding($username, 'UTF-8') || mb_strlen($username) > 120 || preg_match('/\p{Cc}/u', $username) === 1) {
            throw new \InvalidArgumentException('Informe um nome de usuário válido de até 120 caracteres.');
        }

        return $username;
    }

    /** @param array<array-key, SeedUser> $users */
    private function saveUsers(#[\SensitiveParameter] array $users): int
    {
        ksort($users, SORT_STRING);
        $rows = [];
        foreach ($users as $key => $user) {
            $hash = $this->resolveHash($user);
            $rows[] = [(string) $key, $user['username'], $hash, $user['canRead'], $user['enabled']];
        }

        $operatorKey = strtolower($this->operator);
        $grantManagement = $this->enableOperatorOrderManagement && $operatorKey !== '' && isset($users[$operatorKey]);

        return $this->database->transactional(static function (Connection $database) use ($rows, $operatorKey, $grantManagement): int {
            $created = 0;
            foreach ($rows as $row) {
                $created += (int) $database->executeStatement(
                    'INSERT INTO dashboard_users (username_key, username, password_hash, can_read, enabled) VALUES (?, ?, ?, ?, ?) ON CONFLICT (username_key) DO NOTHING',
                    $row,
                    [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::BOOLEAN, ParameterType::BOOLEAN],
                );
            }

            if ($grantManagement) {
                $database->executeStatement(
                    'UPDATE dashboard_users SET can_manage_orders = TRUE WHERE username_key = ? AND can_read AND enabled AND NOT can_manage_orders',
                    [$operatorKey],
                );
            }

            return $created;
        });
    }

    /** @param SeedUser $user */
    private function updatePassword(#[\SensitiveParameter] array $user): bool
    {
        return $this->database->transactional(function (Connection $database) use ($user): bool {
            $usernameKey = strtolower($user['username']);
            $current = $database->fetchOne('SELECT password_hash FROM dashboard_users WHERE username_key = ? FOR UPDATE', [$usernameKey]);
            if (!is_string($current)) {
                throw new \InvalidArgumentException('Crie primeiro o usuário pelo seed para atualizar sua senha.');
            }

            $dashboardUser = new DashboardUser($user['username'], $current, $user['canRead']);
            if ($user['hash'] === '' && $this->passwordHasher->isPasswordValid($dashboardUser, $user['password'])) {
                return false;
            }

            $hash = $this->resolveHash($user);
            if (hash_equals($current, $hash)) {
                return false;
            }

            $database->executeStatement('UPDATE dashboard_users SET password_hash = ? WHERE username_key = ?', [$hash, $usernameKey]);

            return true;
        });
    }

    /** @param SeedUser $user */
    private function resolveHash(#[\SensitiveParameter] array $user): string
    {
        if ($user['hash'] !== '') {
            if (strlen($user['hash']) > 255 || password_get_info($user['hash'])['algo'] === null) {
                throw new \InvalidArgumentException('Use um hash de senha bcrypt ou Argon2 válido.');
            }

            return $user['hash'];
        }

        if ($user['password'] === '' || strlen($user['password']) > PasswordHasherInterface::MAX_PASSWORD_LENGTH) {
            throw new \InvalidArgumentException('Informe uma senha válida para cada usuário selecionado.');
        }

        $dashboardUser = new DashboardUser($user['username'], '', $user['canRead']);

        return $this->passwordHasher->hashPassword($dashboardUser, $user['password']);
    }
}
