import { withThemeByClassName } from '@storybook/addon-themes';
import type { Preview } from '@storybook/react-vite';
import { TooltipProvider } from '@/components/ui/tooltip';
import '../resources/css/app.css';

const preview: Preview = {
    parameters: {
        layout: 'padded',
        controls: {
            matchers: {
                color: /(background|color)$/i,
            },
        },
    },
    decorators: [
        (Story) => (
            <TooltipProvider delayDuration={0}>
                <Story />
            </TooltipProvider>
        ),
        withThemeByClassName({
            themes: { light: '', dark: 'dark' },
            defaultTheme: 'light',
        }),
    ],
};

export default preview;
