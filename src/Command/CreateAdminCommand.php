<?php

namespace App\Command;

use App\Service\UserService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Only an admin can create users, so we need this command for the first admin.
 */
#[AsCommand(name: 'app:create-admin', description: 'Creates an admin')]
class CreateAdminCommand extends Command
{
    public function __construct(private UserService $userService)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('username', InputArgument::REQUIRED);
        $this->addArgument('email', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            // The same service as the API, so the same rules
            $this->userService->create([
                'username' => $input->getArgument('username'),
                'email' => $input->getArgument('email'),
                'password' => $io->ask('Password (8 to 72 characters)'),
                'roles' => ['ROLE_ADMIN'],
            ]);
        } catch (HttpExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success('The admin is created.');

        return Command::SUCCESS;
    }
}
