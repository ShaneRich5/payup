import type { Meta, StoryObj } from '@storybook/react-vite';
import { Info } from 'lucide-react';
import AlertError from '@/components/alert-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { Toggle } from '@/components/ui/toggle';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

const meta = {
    title: 'UI/Surfaces & feedback',
} satisfies Meta;

export default meta;

type Story = StoryObj<typeof meta>;

export const Alerts: Story = {
    render: () => (
        <div className="grid max-w-lg gap-4">
            <Alert>
                <Info />
                <AlertTitle>Heads up</AlertTitle>
                <AlertDescription>
                    Editing items clears the splits you've already assigned.
                </AlertDescription>
            </Alert>
            <AlertError
                title="Something went wrong"
                errors={[
                    'The handle field is required.',
                    'The provider field is required.',
                ]}
            />
        </div>
    ),
};

export const Cards: Story = {
    render: () => (
        <Card className="max-w-sm">
            <CardHeader>
                <CardTitle>Alex</CardTitle>
                <CardDescription>3 bills together</CardDescription>
            </CardHeader>
            <CardContent>
                <p className="text-2xl font-semibold">$205.78</p>
            </CardContent>
            <CardFooter className="gap-2">
                <Button size="sm">Mark as paid</Button>
                <Button size="sm" variant="ghost">
                    Cancel
                </Button>
            </CardFooter>
        </Card>
    ),
};

export const Avatars: Story = {
    render: () => (
        <div className="flex items-center gap-3">
            {['TU', 'AX', 'JD', 'SM'].map((initials) => (
                <Avatar key={initials}>
                    <AvatarFallback>{initials}</AvatarFallback>
                </Avatar>
            ))}
            <Avatar className="size-12">
                <AvatarFallback>TU</AvatarFallback>
            </Avatar>
        </div>
    ),
};

export const Misc: Story = {
    render: () => (
        <div className="grid max-w-md gap-6">
            <div className="flex items-center gap-3">
                <Spinner />
                <span className="text-muted-foreground text-sm">Loading…</span>
            </div>
            <Separator />
            <div className="flex items-center gap-3">
                <Toggle aria-label="Toggle bold">B</Toggle>
                <ToggleGroup
                    type="single"
                    defaultValue="even"
                    variant="outline"
                >
                    <ToggleGroupItem value="even">Split evenly</ToggleGroupItem>
                    <ToggleGroupItem value="custom">Custom</ToggleGroupItem>
                </ToggleGroup>
            </div>
            <Tooltip open>
                <TooltipTrigger asChild>
                    <Button variant="outline" className="w-fit">
                        Hover me
                    </Button>
                </TooltipTrigger>
                <TooltipContent>Copy link</TooltipContent>
            </Tooltip>
        </div>
    ),
};
